# Carlina Library: architecture

**Status:** current\
**Last reviewed:** 2026-12-19, against release 1.7.184\
**Scope:** how the system is built, the rules that hold, and the direction of travel. Order and
status belong to [`IMPLEMENTATION_PLAN.md`](IMPLEMENTATION_PLAN.md).

Carlina Library is the product's neutral name. Code and identifiers still say Free Library; the
"Names" section says which of them stay.

Where today's code and the intended design differ, a section says both. Exact contracts live in
the decision records, indexed by topic at the end.

## The system on one page

- A WordPress plugin with a PHP back end (about 230,000 lines), a React front end in TypeScript
  (about 96,000 lines), one REST namespace and an MCP server for agents.
- WordPress supplies accounts, sessions, capabilities, REST routing, the database, scheduled
  events and the plugin lifecycle. There is no second back end and no account system of the
  Library's own. PHP 8.2 and WordPress 6.9 are the minimums; the
  [support matrix](docs/SUPPORT_MATRIX.md) owns the tested versions.
- One codebase and one migration stream. Installations differ by explicit settings, which
  presets initialise.
- Integrations are optional and sit behind availability checks: BuddyPress, the host and
  its LMS, Google Drive and YouTube, and metadata lookups.
- A host is an optional companion plugin on the same WordPress site that supplies features
  such as courses, membership or site chrome through the Library's versioned contracts. The
  Library works fully without one.
- Files live in storage the Library manages or reads from. Every delivery passes the access
  policy.
- Long work happens outside the request.

```mermaid
flowchart TB
    App["React application: catalogue, reader, My Library, management"]
    Agents["Agents over MCP"]
    Apps["Reading apps"]

    App --> REST["REST routes"]
    Apps --> Feed["OPDS feed and position sync, with app passwords"]
    Agents --> MCP["MCP server"]
    REST --> Services["Services and writers"]
    Feed --> Services
    MCP --> Services
    Jobs["Background work"] --> Services
    Services --> Policy["Access policy"]
    Services --> WP["WordPress: users, capabilities, database, scheduled events"]
    Services --> Storage["Storage and delivery"]
    Services --> Integrations["Optional integrations"]
    Policy --> WP
    Policy --> Integrations
```

WordPress stays because it already provides the parts most costly to get wrong: users, sessions,
capabilities, upgrades and an ecosystem the existing installation relies on. The useful seam is
a neutral core inside WordPress, with integrations and presentation around it.

## Rules that hold

1. **No forks.** The organisational installation, a personal library and a public release run the same
   code and migrations.
2. **Ordinary upgrades.** Existing installations move forward by plugin updates: expand,
   migrate, contract. No release needs an all-or-nothing conversion, and a read never repairs
   the schema or backfills data.
3. **`author_id` means the WordPress user who owns a record.** It is never a bibliographic
   author, an organisation or a publisher.
4. **Existing access keeps working.** Visibility values, direct grants, share tokens, group
   bindings, bookmarks, activity hooks and LMS behaviour are replaced only by additive migration
   with read-through compatibility.
5. **A neutral installation needs nothing but WordPress:** no BuddyPress, host, LMS, Google,
   YouTube or hosted service.
6. **One access policy, enforced where data is saved.** Routes, readers, downloads, MCP tools and
   jobs go through it and do not restate its rules.
7. **Presets write explicit settings.** Code does not branch on a personal mode or an organisational mode.
8. **Retain by default.** A missing source, a failed connector, drift or an uncertain write
   keeps records and files. Removing an item from the catalogue never deletes an original held
   elsewhere.
9. **Private by default.** A member's reading data is private unless the member publishes it,
   and a new installation exposes nothing until an administrator chooses to. One exception
   remains until remediation closes it: a member's bookmark list is public unless they opt out.
10. **An editor publishes.** Output from an agent or a processor arrives as a draft or a new file
    version and is published by a person with the right to do so.
11. **Secrets stay on the server.** Credentials never reach the browser, exports, logs or
    diagnostics.

## Names

The rename changes what people see: the plugin name and header, the readme, the documents, the
Composer package and the repository. These identifiers stay, as documented compatibility names:

| Identifier | Owner | Why it stays | Neutral alias |
| --- | --- | --- | --- |
| Plugin folder and main file `free-library/free-library.php`, and the ZIP root `free-library/` | WordPress plugin lifecycle; this repository | Sites activate the plugin by that path, so renaming it deactivates the plugin everywhere; the archive contract names the same root | The header and product name say Carlina Library |
| Text domain `free-library` | WordPress i18n; this plugin | The catalogues, template paths and `languages/` files are published under it, and a WordPress.org submission would decide the slug | None; the product name is a proper name, not translated copy |
| `FREE_LIBRARY_*` constants, `Free_Library_*` classes and `free_library_*` functions | This plugin | Every include, hook and integration in the codebase and in dependent installations uses them | None |
| `free_library_*` tables, options, user meta, post meta and transients | This plugin; existing installations | They hold stored data, and other plugins and the host read some of them; a migration is a separate, higher-risk change | None |
| `free_library_*` hooks, actions and filters | This plugin; site code and integrations | Existing callbacks register on those names | `free_library_product_name` is the filter that renames the product |
| REST namespace `free-library/v1` | This plugin; REST clients | Existing clients, stored URLs and the MCP endpoint path use it | None |
| Shortcode `[free_library]` and its variants | This plugin; existing content | Posts and pages in the database contain it | None |
| WP-CLI command `wp free-library` | This plugin; operator scripts and runbooks | Existing scripts and documentation invoke it | None |
| JavaScript globals `freeLibrary*` and storage keys `free-library-*`/`freeLibrary*` | This plugin; browser code and cached assets | The server bootstrap and the built bundle must agree, and storage keys persist in visitors' browsers | None |
| MCP server name `free-library` and URIs `free-library://...` | MCP clients and their configuration | Client configuration, prompts and generated guidance refer to them | The server title and instructions say "the Library" |
| MCP metadata `free-library/*` and `net.iarf.free-library/*` | MCP clients; host contracts | They are published contract keys; the `net.iarf` form is the retained legacy alias | The neutral `free-library/*` key is published beside the legacy one |
| Shared `iarf_*` names in the contracts with the host and in the vendored review contract | The host and this plugin | Both sides read and write them in their shared contracts | None |
| Google Drive folder names "Free Library subtitle archives" and "Free Library resource archives" | Existing Drive folders | Already uploaded archives live in those folders; renaming would orphan them | None |

An installation may give its own instance any name; the original installation keeps the name Free
Library.

## Vocabulary

These words name different things and are kept apart in code, interfaces and copy.

- **Account.** A WordPress user: the one who signs in, holds capabilities and owns records.
  User `0` is anonymous and can own nothing. A library "just for me" is one owner account with
  the people features hidden.
- **Installation identity.** Who the library belongs to, a person or an organisation: name,
  logo, contact and legal links, publisher defaults. It brands pages and exports and holds no
  permissions. One per installation.
- **Bibliographic creator.** A person or body responsible for a work. A creator may be linked
  to an account, and the link grants nothing.
- **Audience.** Who may discover and use a resource.
- **Share link.** A revocable credential that grants a narrow audience.
- **Group.** A BuddyPress group, where BuddyPress is installed: members, a group library,
  activity.
- **Workspace.** A native collaboration boundary without BuddyPress. Deferred; the word is
  reserved.

## Presets and settings

The setup assistant offers presets and turns the choice into settings an administrator can see
and edit.

| Preset | Accounts | Default audience | Public catalogue | Typical use |
| --- | --- | --- | --- | --- |
| Personal Vault | One owner | Private | Off | A private research library |
| Private Circle | Invited people | Private, shared by name | Optional | Family, friends, a small research group |
| Personal Publisher | One owner, optional contributors | Drafts private, published works public | On | One's own writing or a curated list |
| Organisation Library | Members with roles | Configurable | Optional or on | Libraries, associations, teams |
| Organisational (`iarf_organization`) | As today | Unchanged | Unchanged | The organisation's installation |

Private Circle and Organisation Library rest on WordPress roles, named sharing and, where
installed, BuddyPress groups. How an installation is deployed (inside an existing site or as the
packaged distribution, at the root or on a subpath) is independent of its preset.

Features resolve from four inputs: the stored settings, whether an integration is available,
the current account's capabilities, and runtime health. The front end receives the result as
typed configuration and never infers the product from global variables or plugin names.

Setup is resumable, repeatable and versioned, previews what it will change, and applies each
domain through its own confirmed step. An existing installation is adopted by recording its
present behaviour first, with rollback. Activation itself does almost nothing.

## Roles and capabilities

Sixteen Library capabilities cover the operations; the role templates Administrator, Manager,
Editor, Contributor and Member are conveniences for assigning them. Public readers have no role.
Setup may add a template's capabilities to an existing WordPress role, only after a separate
confirmation, and never creates roles or assigns users.

## Access

Every decision is about a named operation: discover in lists, search and feeds; view metadata;
read or stream; download; annotate or comment; edit; share; publish and allow indexing;
administer or moderate. A decision returns allow or deny, a stable reason code and whether the
answer may be cached. Reason codes make denials testable and let the interface explain them.

An audience has independent dimensions, so that "public" does not silently mean public
download, public comments and search-engine indexing at once: who belongs (owner, named people,
a group, all members, link holders, the public), discovery, interaction, acquisition (read,
stream, download) and indexing.

Older access data maps into the policy before any of it is rewritten: private ownership stays
private; `shared_access` is a grant to named accounts; existing tokens are link grants;
`bp_group_id` is resolved through the BuddyPress adapter; LMS rules are an extra constraint
from the LMS.

Rules worth knowing:

- An unpublished item reaches only the people who may edit it, on every read.
- Lists, counts, facets, author pages, feeds, sitemaps and covers use the same predicates as
  the item itself. A count never reveals what a list would hide, and a failed read is not shown
  as zero results.
- Reader, download and cover credentials prove current authority again when they are used. A
  link issued yesterday does not outlive a revoked grant.
- A work reached through an author page is shown only if it and its parent are visible to the
  same person.
- Facet responses are never stored in a shared cache.
- A collection is publicly indexable on its own visibility alone, an empty one included. That
  rule does not quietly gain item joins or group checks; changing it is a decision of its own.
- A collection embedded in a page is rendered for the anonymous visitor only, with at most 100
  members, titles and links only, and no-store headers on the page.
- A generated periodical cover draws only on issues that pass every anonymous check themselves.
  The single exception is the check that issues are not a top-level catalogue type.

**Today and direction.** The policy service exists and the delivery paths use it. The December
2026 review found that many checks on writes still sit in REST controllers while the writers
save what they are given, so each new route or tool is a possible bypass. The direction is
"writers enforce, controllers translate": publication, visibility and access changes are
checked inside the writer or the policy service, and service-level tests with a principal who
is not an editor prove it. Share links are stored as hashes, name one object and one person, can
end by themselves and are checked anew at every use
([ADR-0213](docs/adr/0213-links-for-people-without-an-account.md)). The long-lived token that an
object may still have from before keeps working until somebody ends it.

## Data and writes

- Tables carry the `free_library_` prefix. Schema changes are additive and run through explicit
  upgrade or maintenance commands with a preflight, a bounded apply and a verification.
- A write belongs to one operation and reports what happened truthfully, including partial and
  uncertain outcomes. Database transactions never span a call to a provider.
- Editorial and file commands are revision-checked and repeat-safe. A partial update is a
  sparse command: a field that was not sent keeps its value, and a set (terms, relations) is
  replaced only for the keys supplied.
- A list is complete or says that it was cut short.
- WordPress's personal-data export and erasure cover reader data, received grants and connected
  reading apps (name, when made and last used; never the password hash). Deleting an account
  removes its app passwords.

**Today and direction.** The review found places that break the last three rules: routes built
for the whole editor form used for single-field changes, lists cut at a silent limit, and
residue left after erasure. Remediation fixes them and adds shared plumbing: one small set of
input helpers (strict id, bounded string, strict boolean, UTC time), one database-result helper
that tells an error from zero rows, one file-write helper that checks the byte count, batch
loaders in place of a query per row, and an uninstall routine.

## The catalogue

- **Items** are typed records (book, article, periodical, issue, recording, course and others;
  types are configurable) in a hierarchy. Some types are subsidiary: they appear under a parent
  and not in the top-level catalogue.
- **File versions.** An item's files and media are versions with a role: `main`, `dub`,
  `subtitle`, `transcript` and `translated_document`. Reading places, bookmarks and
  notes belong to the exact copy; switching from PDF to EPUB does not translate a page into a
  location.
- **Creators and credits.** Canonical creators with aliases, printed credits as they appear in
  the source, and merges that keep every reference.
- **Tables of contents** belong to the exact file version, with a draft and a published
  snapshot under one revision. EPUB navigation or an analysis of a PDF may start a draft; only
  an editor publishes. A published contents is bound to a fingerprint of its file and is hidden
  when the file changes. Labels keep the numbering printed in the source.
- **Multipart books.** A whole publication, its published parts and its digital copies are
  distinct. A contents entry may be marked as a part; parts may also be separate records under
  the book.
- **Periodicals.** A parent with issues, ordered by year and issue, with a generated cover
  collage when the parent has no cover of its own.
- **Editions and translations.** A translated document is an ordinary item linked to its
  original and may pin the exact source file. Translated titles and descriptions of the same
  item are a different thing (see "Multilingual catalogue").
- **Collections** hold items by explicit add and remove commands, may belong to a group, and
  are shared by name or by link.
- **Dates, languages and bibliography** are stored as explicit claims that keep unknown values
  and precision. Clocks and translated labels never invent bibliographic facts.

**Direction:** an authority state and external identifiers for creators, kinds of contribution
and an optional reviewed work identity for contents entries, search across contents, and ingest
provenance kept apart from display metadata.

## Reading

The reader runs in the browser: EPUB through epub.js behind an adapter, PDF through PDF.js.
Reading places, highlights and notes are saved per person and per copy, bounded in size and
never cached publicly. Display preferences (theme, E-ink, columns, text size) stay in the
browser; the server keeps none. Opened books are kept in the browser per person, except private
items, link-shared items and very large files; large PDFs load by range.

Footnotes open as previews built from an allowlist of markup, never as raw book HTML. Citations
keep contributor roles (a translator is not an author) and invent nothing that is missing.

Recordings play from YouTube or stored video with caption tracks. Audio files can be uploaded
and have no player yet; one with saved place, chapters and speed is planned.

**Risk.** epub.js has had no release since February 2022. An evaluation of Readium's web
toolkit behind the same adapter is planned; saved places and notes must survive any change.

## Files, storage and delivery

**Today:** WordPress uploads and a private root outside the web root, Google Drive, an S3 bucket
(ADR-0200), and YouTube for video. An administrator chooses where new files go; covers,
photographs and subtitles always stay on the server. Privately stored files can be encrypted with an installation key. An administrator can
export the key for backup; it cannot be replaced.

Administrators see every stored file in Library Management's Files tab: where it is, its size,
who may see it and what uses it (ADR-0197). A background look finds them, every day and on
request. It walks the storages, reads the catalogue for whatever names a file, and says what is
used, not used, missing or in the trash. It changes no file, and the files of a storage that cannot
be read stay in the list as they were last seen.

A person can delete files that nothing uses, or set unused Drive files aside (ADR-0199). The whole
database is searched first and the catalogue read again under a lock; a Drive file goes only when
the Library made it, and into Drive's bin.

The files that items offer can be moved between the server, Drive and the bucket (ADR-0201), and
the files of a source copied into the Library (ADR-0198). Both work in the background, check the
copy, and only then let the versions name the new file, in one transaction. A plain copy is
compared with the original, an encrypted one by its size as stored. The original of a moved file
stays until a person deletes it. A moved file lies where anyone with its address can fetch it only
when a visitor may read every item that names it; a file copied from a source starts out private.

One reader (`Free_Library_Stored_File`) and one writer (`Free_Library_File_Store`) stand before
the three places. Nextcloud and WebDAV stay sources, not places for uploads (ADR-0197).

- **Delivery** turns an allowed policy decision into a stream, a protected route or a
  short-lived signed address. Controllers and readers never build file paths or provider
  addresses. Members-only files always go through the download route.
- **Lifecycle.** An attached file can be put in the trash, restored and purged; a replaced PDF
  or EPUB is kept for 30 days by default and can be kept indefinitely. Deleting a catalogue
  item is a separate act.
- **Automatic physical clean-up is switched off.** A snapshot that shows no references does not
  prove a file is unused. It is enabled only when every writer that can reference a file
  coordinates with retirement. A person can delete unused files (ADR-0199): the whole database is
  searched and the catalogue read again under a lock, but a mention that another plugin writes
  after the search has passed is not seen.
- **Content hash.** The stored hash describes the location. A hash of the content on every
  stored file is planned; safe attachment, duplicate detection and lineage need it.
- **File management** means: see every stored file with its item, size and location; replace
  it, move it between storages, trash, restore and purge it; find files that nothing uses.
- **Private media root.** Files that must never be served directly are kept under one
  private root outside the document root. The root is configurable through a
  `wp-config.php` constant and a filter, defaults to a sibling directory of the WordPress
  install, and must be writable by PHP. When the configured or default root is not usable,
  the administrator sees a clear error instead of an upload failing without a hint.
  Directories and files under it are created with owner-only modes, and the root's
  ownership is documented for container installs.

## Getting material in

**Today:** upload in the editor, adoption of an existing Google Drive file, video by YouTube
reference, and metadata lookup. Private PDFs staged through Drive never sit in a shared folder.
Where an operator allows it (experimental), a scan reads what a folder holds, on the server, on a
Nextcloud or WebDAV server or in S3-compatible storage; a person reviews the works it found and
adds them as drafts that read their files in place (ADR-0175 to ADR-0189). Details that the files
do not give can be looked up by DOI or ISBN, where a source has that switched on (ADR-0187).

**The import machinery.** In August and September 2026 the foundations of a source and import
system were built. Sources use its source registry, with secrets kept outside ordinary settings,
the allowlist of local folders, the scans that resume and the durable job store; the rest was never
run and is removed (ADR-0196). The tables made for it stay in the schema. All of it ships labelled
experimental. Its decisions keep their value as constraints for whatever is switched on:

- Only folders an administrator has allowed, with containment checked on the real path. The
  browser never picks from the server's file system.
- Never read or write Nextcloud's own data directory; go through WebDAV.
- Another server is asked only over HTTPS and at a public address, unless the operator names its
  host, and only with reading requests (ADR-0184, ADR-0188).
- A source observation, a catalogue binding and a file the Library owns are three things.
- Jobs carry opaque ids and never policy grants, credentials or paths.
- A finding is not permission to create, bind, copy or delete.
- PHP cannot interrupt a call stuck on a network mount. Source files are read in the worker or
  the request all the same, within limits on their size; ADR-0177 says why not in a child
  process, and what a stuck worker costs.
- Before any source writer or worker is registered, its stores must be shown to behave correctly
  when a commit or a rollback fails or throws: a rollback that returns false or throws blocks the
  instance instead of passing for a clean one.

Every source is reconciled after each scan (ADR-0183): files that are gone are marked,
items follow files that moved, and changed files are accepted or held for review. A Nextcloud is
connected by its Login Flow, another WebDAV server by a login, a bucket by an access key; each
credential is encrypted with a key that only `wp-config.php` holds.

A source can be scanned by itself every day or week (ADR-0191).

A source can be removed (ADR-0195). Its password, its scans, its works in the review and the
drafts that nobody has edited go with it; other items stay without their file. A background job
does this in steps that can be repeated, and files at the source are never touched.

**Direction.** A readable source is never treated as writable; writing to a Nextcloud or a
bucket and trashing an original there are separate, later capabilities.

## Background work

**Today:** WordPress scheduled events, WP-CLI commands, and several purpose-built queues
(periodical covers, share notifications, deferred captions, the clean-up journal), plus the
claim, lease and submit tables of the translation runs. Native tools (Poppler, cwebp, PDF
outline extraction) run as supervised child processes with time and output limits; each is
optional and has a fallback.

Sources run on the durable job store, through one bounded runner on WP-Cron and WP-CLI
(ADR-0176).

**Direction:** that runner for everything else too. A fourth mechanism is not
added. A CLI worker serves large libraries so that work does not depend on web traffic.

**Helpers.** PHP coordinates and decides; C does the heavy lifting already (hashing, ZIP, XML).
Where PHP is the wrong tool (network mounts, concurrency, watching folders), an optional helper
may do the work: a standard program such as rclone or a small tool of our own, installed by the
administrator or carried in the container image, found at run time as Poppler is. A helper
reports facts and never decides access. A plain install works without any.

## Processors and derived editions

A processor is an outside system that makes a new form of a work: Pandrator (audiobooks,
transcripts, captions) and Carlina Documents (scan to EPUB, translation). The Library does no
OCR, speech or conversion itself and bundles no processor.

- A result arrives as a new file version (an audio edition, a transcript, captions) or as a
  draft (a table of contents, catalogue text). An editor publishes.
- Every result carries its lineage: the content hash of the source file, the processor and its
  version, the model where one was used, and the hash and size of the output.
- The basis for making a derived edition (public domain, a licence, the rights holder's
  permission) is recorded on the item before the edition can be published. The Library
  refuses to publish an edition without it, and shows it to readers.
- Metadata, cover and contents from an uploaded EPUB stay in PHP, so that a plain install needs
  no service.

**Today and direction.** Processors are driven by agents that hold access to both sides over
MCP. An EPUB made from a PDF comes back through a checked and repeat-safe command, waits where
only editors see it, and keeps a record of how it was made (ADR-0209). Recordings follow
with the audio player. Direct connections (a request queue in the Library that calls a processor's API)
come later and only if the pilots justify them. A connection to Pandrator shared with the
host is acceptable only as a small contract each product can carry alone: the same origin
setting, a separate token for each.

## Interfaces: REST, MCP and agents

- **REST.** One namespace. The browser uses WordPress cookies and nonces. Full item reads are
  complete within stated budgets or refused as a whole, and long outlines are paged.
- **MCP.** Today a custom server inside the plugin speaks the 2026-07-28 protocol and three older
  revisions, and reports a contract version and a hash of its tool schemas so that clients know
  when to refresh. An agent acts as an account, through an Application Password or, with the
  optional MCP Connect companion, through OAuth. It can do what that account can do and no
  more. Writes can be previewed with `dry_run`.
- **Direction.** Smaller default payloads and tool list, one resolved actor per call, a rate
  limit per actor. Then, if the trial succeeds, Library operations registered as WordPress
  abilities with the official MCP adapter carrying protocol and transport, and the custom
  server retired at parity. WordPress 6.9, the plugin's minimum, is the first version with the
  Abilities API.
- **An in-app assistant** would be one more client of the same operations, with the same
  permissions, previews and confirmations. It is not planned yet.

## Integrations

Three tiers:

1. **Core** works on plain WordPress.
2. **Community** is BuddyPress, for any adopter: group libraries, activity, notifications,
   profiles and avatars.
3. **Platform** is the host and its LMS, another product that will be opened too,
   joined through versioned contracts.

An organisation installation is an identity and a set of defaults, selected by the
`iarf_organization` preset. Integrations stay in the plugin behind availability checks; there is
no separate organisational package.

An integration is reached through a small adapter for one job (membership, groups, activity,
directory, creator links, extra policy), never through one large organisation interface. When an
optional host is absent, behaviour is neutral. When it is present and unhealthy, the answer is
"unavailable"; local permission never stands in for it.

**The LMS boundary.** Course resources have two owners. The host owns placement, course
access, revisions and publication; the Library owns file versions, document processing,
navigation and delivery. Two versioned gateways connect them, one for published course
projections and one for authoring. A resource explicitly owned by a course needs the current
gateway and is refused when it is absent, incompatible or failing; an ordinary Library item
linked from a course keeps ordinary Library rules. A WordPress editor's capability is not
course access.

**Shared contracts.** The appearance, translation, review and equivalents contracts are copied
byte for byte from the host and pinned by hash tests. They move to one public
repository so that a public Library does not depend on a private source.

**External services**, all opt-in and documented with what is sent: Google Drive and YouTube
(storage and video), Google Books, Open Library, OpenAlex and DOI resolution (metadata and
covers). No telemetry, and no hosted Library account.

## Multilingual catalogue

- The language of a resource and the language of the catalogue are separate. Discovery by
  language uses the real languages of the files; a translated title does not make a book
  available in that language.
- Titles and descriptions can be translated per item. The published text stays live while a
  new draft is edited, and each publication is kept as a version.
- Published translations of public items have their own addresses under a language prefix, with
  canonical and alternate links; the catalogue listing has prefixed addresses too. The set of
  prefixes is a closed list of six today, chosen for the organisational installation. Direction: a neutral
  install takes its English variant from the WordPress locale, and the list is derived from
  settings only when an adopter needs that.
- **Translation runs**, off by default, let an agent translate catalogue text in batches under
  a lease: start, claim, submit. A run ends as drafts, as a hand-in for review or, for an editor, as a
  publication. A second model can check what a model wrote. The record keeps whose text each
  translation is and how it was reviewed, and nothing public presents a model's review as a
  person's.
- **Review** follows the shared review contract: a queue, intents, history, restore and
  confirm, with suggestions from readers.

## Front end

- React (the copy WordPress ships) and strict TypeScript, mounted in a shadow root so that the
  host theme and the application do not style each other. Several roots can share a page;
  toasts and dialogs render in one portal.
- React draws the whole visible interface. The server keeps routing, metadata, canonical
  addresses, robots rules, sitemaps, the first authorised data in the page, and a minimal
  fallback without JavaScript.
- Library management lives in the application, including settings and setup.
- Styles come from the Library's own utilities and the appearance tokens, each with a
  fallback. The interface must look right under any theme and depend on no host theme's classes,
  markup or fonts.
- The host adapter is a named contract, not an implicit guess: the
  `free_library_host_adapter` option is `'iarf'` or `'none'`. A fresh install writes
  `'none'`; only an older installation that has no such option keeps the legacy adapter,
  so its presentation does not change. The adapter is presentation only; identity,
  policy and storage never depend on it.
- Interface fonts belong to the host: the optional adapter stylesheet carries the host's fonts
  and other host-theme rules. It sets `--iarf-font-body` and `--iarf-font-heading`
  (or the WordPress font presets), which the Library reads, and
  `--free-library-theme-font-body`/`--free-library-theme-font-heading` let one installation
  override them. The reader's own fonts ship with the plugin. No brand font is named in the
  neutral stacks, so an absent font falls through to the system stack.
- Text goes through gettext; the interface translations are served as a versioned, cacheable
  file.
- No native `alert`, `confirm` or `prompt`. Confirmations are asynchronous and deny when the
  dialog provider is missing or busy.

**Direction, from the review:** host-specific styles in an adapter, dialogs that trap focus by
default, DOM helpers that know about the shadow root, one unsaved-changes hook, and tests that
call each route with the payload the application really builds.

## Distribution

- **The plugin ZIP** is the product. Every other form carries the same artefact.
- **GitHub Releases** first, with checksums and an attestation, and the `Update URI` header so
  that the build does not pose as a directory package.
- **WordPress.org** later. Its rules apply to that build: the text domain equals the slug,
  external services are disclosed, built JavaScript has public source, and no binaries or
  downloaded code.
- **A Compose bundle** for people who want the whole thing: WordPress, a database, the same
  ZIP, the theme below as a stable neutral presentation, a bootstrap command that calls
  the same setup operations as the assistant, and an optional worker. Root and subpath
  addresses are separate acceptance cases. Activating or updating the plugin on an existing
  site never installs or switches a theme.
- **A Playground demo** for the catalogue, the reader and setup.

### A site that is only a library

`theme/carlina-library-app` gives the application the whole window (ADR-0211). It holds looks:
colours, a template without header and title for the page with the `[free_library]` shortcode,
templates for ordinary pages, the login page's style, icons and a manifest for "Add to home
screen". What such a site has to do is the plugin's, behind two theme features that any theme
can declare with `add_theme_support()`:

- `carlina-library-account-menu`: the application's bar gets the person's own links
  (`Free_Library_Account_Menu`, `AccountMenu.tsx`), or "Log in" for a visitor.
- `carlina-library-start-page`: the bare start address and a login without a destination lead to
  the catalogue (`Free_Library_Start_Page`). Where the catalogue is the site's front page, the same
  class keeps the page's own address and leads the start address there, under any theme (ADR-0215).

Without these declarations nothing changes, so a site with a header of its own never shows two
menus. The theme is not part of the plugin ZIP; `npm run zip:theme` packs it from the commit.

### The container

`container/` makes an image of WordPress, the plugin and that theme, which runs as web server
and as worker beside a MariaDB ([guide](docs/CONTAINER.md)). The plugin does not know about it.

- **The program belongs to root.** The web server runs as `www-data` and can write only to the
  uploads and to one folder of its own (keys, private files, the database as it was before an
  update). The program is not in the base image's web folder, because that image declares it as
  a volume and Compose hands such a volume on to the next container: an update would keep
  running the old program.
- **`container/bin/library`** is the image's one command: `start`, `work`, `backup`,
  `restore`. `start` makes the library the first time. When the program in the image differs
  from the one in the database it copies the database first, then updates. The worker leaves
  the jobs alone while the two differ.
- **`container/mu-plugins/library-site.php`** is what such a site needs beyond plugin and
  theme: the first owner, who comes in with a code from the log; closed doors for visitors
  unless the setup made the catalogue public; no calls to WordPress.org.
- **`container/test.sh`** uses a built image as an owner would. The container workflow runs it
  when `container/` or `theme/` changes.

## Open source

The licence is GPL-2.0-or-later. Notices are generated from the lock files and checked. Public
documents are an explicit projection: every document is classified, public ones may not link to
private operator records, and an audit rejects real hosts, paths and credentials in them. The
state of publication is in [`docs/OPEN_SOURCE_READINESS.md`](docs/OPEN_SOURCE_READINESS.md).
The project's names and logos need a trade mark policy separate from the software licence.

The public repository is a new one that started from a clean tree. At first it received an
export of each release train, built from that classification; since 20 December 2026
development happens in it and operator records live outside the tree. CI runs the public
documentation audit and the public tree guard on every pull request and every push to `main`.
Locally, the pre-push hook that `npm run hooks:install` installs runs the guard only (private
patterns, identities and generic checks on the tree and the pushed commits), not the audit.

## Portability and interoperability

Leaving with your work must be possible. In order of what clients use:

1. catalogue export as versioned JSON, by WP-CLI and an administrator-only route, with secrets
   left out;
2. an OPDS 1.2 catalogue for reading apps ([guide](docs/READING_APPS.md));
3. KOReader progress sync;
4. catalogue import;
5. later: OPDS 2.0, annotations in the W3C format with EPUB CFI selectors, MARC output, and
   OAI-PMH if a library asks.

A backup is the database, the files the Library manages and the installation key.

## Risks

| Risk | Answer |
| --- | --- |
| A private item leaks through search, a feed, a cover, a download, SEO or MCP | One policy, checks in the writers, and tests for anonymous and non-member access on every delivery path |
| The two sides of the application drift apart | Contract tests with real payloads; shared types |
| Removing organisation assumptions changes organisational behaviour | Characterisation tests, the organisational preset, a neutral-install test lane |
| Code is built ahead of any use | Journey first: the thinnest working path is released, then hardened |
| A large import overloads WordPress or duplicates items | Bounded jobs, a dry run with review, hashes, a CLI worker, reconciliation |
| File access damages Nextcloud or escapes a folder | WebDAV only, allowlisted folders, containment checks, read-only by default |
| Credentials leak | Server-side secrets, redaction, least privilege |
| The reader engine is unmaintained | The adapter boundary and the Readium evaluation |
| The plugin and the container drift | Both built from one tag and one ZIP |
| A public release exposes private material | The documentation projection, history and secret scans before publication |
| Migration cannot be undone | Expand, migrate, contract; backups; rehearsal on a development installation |

## Not in scope

- Moving the back end away from WordPress, or replacing WordPress users.
- WordPress Multisite as a tenancy model, or several organisations in one installation.
- A custom JWT scheme for browsers. A detached client, if one is ever needed, is served from
  the same origin first.
- Bibliographic authors as accounts.
- Browsing the server's file system from the browser.
- Anonymous comments or uploads by default.
- A required hosted service, telemetry or AI provider.
- DRM and lending, circulation, a podcast or comics server, a native app.
- Built-in OCR, speech or document conversion.

## Decision records

The records in [`docs/adr/`](docs/adr/README.md) keep each decision as it was made, with its
reasoning and limits. They are history: a record is superseded, not rewritten. Write a new one
only when a public contract, the data model or a security boundary changes; everything else
belongs in this document or the plan.

| Topic | Records |
| --- | --- |
| Installation context, feature registry, configuration ownership | 0001, 0002, 0005, 0022 |
| Vocabulary, policy decisions, capabilities | 0003, 0004, 0008 |
| Setup, presets and adoption | 0010, 0011, 0013 to 0018, 0020, 0021, 0023 |
| Packaged distribution and shell theme | 0019, 0211 |
| Agents: taking in a library, checking what was found | 0212 |
| Public documentation projection | 0024 |
| Source, storage and delivery boundaries; WebDAV identity and egress | 0007, 0012 |
| Import machinery: contracts, configuration, jobs | 0025 to 0030 |
| Import machinery: local folders, managed files, scans | 0031 to 0040 |
| Import machinery: analysis and review | 0041 to 0046 |
| Import machinery: application and recovery | 0047 to 0049 |
| Import machinery: source loss, retention, clean-up requests | 0050 to 0054 |
| Import machinery: execution and the supervised child | 0055 to 0058 |
| Import machinery: what was removed | 0196 |
| Tables of contents; multipart books | 0059, 0066 |
| Editorial and file commands; file trash | 0061, 0067, 0070 |
| Recommendations | 0060 |
| Document translations; language; prefixed addresses; localisation records | 0063, 0071, 0170 to 0173 |
| Front-end administration, React-first rendering, quick filters, E-ink | 0064, 0156, 0158, 0155 |
| Facets, search, reader loading | 0065, 0072, 0069 |
| Maintenance first (closed) | 0073 |
| Activity and comments | 0074, 0091 to 0093, 0144 |
| Completion of writes and their follow-ups | 0088, 0089, 0095 |
| YouTube projection, conversion and retirement | 0076 to 0078, 0099, 0100, 0106, 0107, 0109, 0129 |
| LMS gateways, projections and course resources | 0006, 0009, 0079 to 0085, 0101 to 0103, 0110, 0111, 0115 to 0117, 0119, 0143, 0145, 0146 |
| Subtitles and captions | 0062, 0068, 0090, 0157, 0161, 0162, 0164 |
| Reconciliation | 0097, 0098 |
| Canonical media and images; storage retirement; encrypted content | 0075, 0086, 0087, 0094, 0096, 0104, 0105, 0108, 0112 to 0114, 0118, 0120 to 0122, 0125, 0126, 0130, 0131, 0163, 0165 |
| Dates, publishers, bibliography and language storage | 0123, 0124, 0127, 0128 |
| Bookmarks | 0132, 0133 |
| Collections and sharing | 0134 to 0138, 0140 to 0142, 0148 |
| PDF previews | 0139 |
| Media credentials; unpublished items | 0147, 0174 |
| Google authorisation; private PDF staging | 0149, 0151 |
| MCP with OAuth | 0150, 0152 to 0154 |
| Authors and categories | 0159, 0160 |
| Item read projections | 0166 to 0169 |
| Sources: links, scans, review, drafts, Nextcloud, WebDAV, S3, removal; guided setup | 0175 to 0191, 0195 |
| Reading apps; catalogues from files | 0192 to 0194 |
| Stored files: the list, copying, deleting, buckets, moving | 0197 to 0201 |

## References

- [WordPress roles and capabilities](https://developer.wordpress.org/plugins/users/roles-and-capabilities/)
- [WordPress REST authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/)
- [WordPress privacy hooks](https://developer.wordpress.org/plugins/privacy/privacy-related-options-hooks-and-capabilities/)
- [WordPress plugin directory guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)
- [WordPress `Update URI` header](https://make.wordpress.org/core/2021/06/29/introducing-update-uri-plugin-header-in-wordpress-5-8/)
- [WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/)
- [WordPress MCP adapter](https://github.com/WordPress/mcp-adapter)
- [Official WordPress container image](https://hub.docker.com/_/wordpress/)
- [Nextcloud WebDAV API](https://docs.nextcloud.com/server/stable/developer_manual/client_apis/WebDAV/basic.html)
- [Nextcloud Login Flow v2](https://docs.nextcloud.com/server/stable/developer_manual/client_apis/LoginFlow/index.html)
- [Nextcloud Local External Storage](https://docs.nextcloud.com/server/stable/admin_manual/configuration_files/external_storage/local.html)
- [Amazon S3 presigned URLs](https://docs.aws.amazon.com/AmazonS3/latest/userguide/using-presigned-url.html)
- [OPDS 1.2](https://specs.opds.io/opds-1.2) and [OPDS 2.0](https://specs.opds.io/opds-2.0)
- [KOReader sync server](https://github.com/koreader/koreader-sync-server)
- [Readium web toolkit](https://github.com/readium/ts-toolkit)
- [W3C Web Annotation Data Model](https://www.w3.org/TR/annotation-model/)
- [EPUB Canonical Fragment Identifiers](https://w3c.github.io/epub-specs/epub33/epubcfi/)
- [SPDX specifications](https://spdx.dev/use/specifications/)

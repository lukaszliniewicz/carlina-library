# Carlina Library: plan

**Status:** current\
**Last updated:** 2026-12-19\
**Architecture:** [`ARCHITECTURE.md`](ARCHITECTURE.md)

Carlina Library is the product's neutral name, decided on 17 December 2026. The code, the plugin
header and the other documents say Free Library until the rename in step O, the plan's
public-release stage, and the organisational installation goes on calling its own instance the
Free Library.

## How to use this document

This is the only forward-looking plan. It says what the product is for, where things stand, the
order of work, and which decisions are settled or open.

- [`ARCHITECTURE.md`](ARCHITECTURE.md) describes how the system is built and the rules that hold.
- [`docs/adr/`](docs/adr/README.md) keeps decisions as they were made; the architecture lists
  them by topic.
- A release is recorded by its annotated Git tag. The older implementation ledger is not
  published and receives no new entries.
- Statuses are **Done** (released and checked on a real installation), **Now**, **Next** and
  **Later**.

When a step finishes, update its status here and, if a rule changed, the architecture. Only the
step in hand and the one after it are described in detail; later steps are sized when they become
Next.

## What it is and who it is for

Carlina Library is a WordPress plugin for keeping, reading and publishing a library. It serves
two audiences with one codebase:

- **An organisation, community or publisher** that curates a library for its members or the
  public: an association's archive, a periodical with its back issues, a publisher's list.
- **A scholar or reader with a private research library**: their own books, articles and scans,
  often already in Nextcloud or a folder, read in the browser with notes and citations and shared
  with nobody or with a few named people.

Both get:

- a rich catalogue: periodicals and their issues, multipart works, tables of contents with
  contributors, editions and translations linked to each other;
- reading in the browser (EPUB and PDF) with highlights, notes, citations and saved places, and
  recordings with captions;
- access that runs from public, through members and groups, to one named person;
- a multilingual catalogue with reviewed translations of titles and descriptions;
- community features where BuddyPress is installed: group libraries, activity, notifications;
- operation by AI agents over MCP, with the permissions of the person they act for.

It is deliberately not:

- a podcast or comics server (audiobooks are in scope: they are works like any other, and play in
  the browser);
- a lending system with DRM (ticket #681 decides whether to pilot Readium LCP);
- a library management system with circulation;
- an OCR, speech or conversion engine: processors such as Pandrator and Carlina Documents do
  that work, and the Library records where each result came from;
- a sign-on system: accounts are WordPress accounts, and single sign-on comes from WordPress
  plugins;
- a native app: reading apps connect through OPDS.

## Principles

1. **One codebase.** The organisational installation, a personal library and a publisher's catalogue run
   the same plugin and the same migrations. Presets write explicit settings; code never branches
   on a mode.
2. **WordPress is the back end.** It supplies accounts, sessions, capabilities, REST, the
   database and the plugin lifecycle. There is no second back end.
3. **Journey first.** A feature starts as the thinnest thing a person can do from start to
   finish, is released, and is then hardened. The import machinery built before any journey used
   it (about a fifth of the back end, declared and never run) is the lesson.
4. **Writers enforce, controllers translate.** Access, publication and visibility checks belong
   in the code that saves, so that every route, MCP tool and command passes them.
5. **Private by default.** A member's reading data (progress, notes, shelves, bookmarks) is
   private unless the member publishes it. A new installation publishes nothing until someone
   says so. Bookmark lists are private unless the member made them public (1.7.182).
6. **Retain by default.** A lost source, a failed connector or an uncertain write never deletes
   catalogue records or files.
7. **Three tiers of integration.** The core works on plain WordPress. Community features come
   from BuddyPress, for any adopter. The host and its LMS are another open product,
   joined through versioned contracts. An organisation installation is an identity and a set of
   defaults.
8. **Helpers are optional.** PHP coordinates and decides. Heavy or long work runs outside the
   request, in a worker, a standard tool or an external service, through a small contract whose
   results can be checked. A plain install does everything a small library needs.
9. **An editor publishes.** What a processor produces waits, unseen by readers, until somebody
   who may edit the item publishes it, and a derived edition needs its rights basis recorded
   first. An agent may do whatever the person it works for may do, and the record says when an
   agent did it.
10. **No telemetry, no hosted account, and you can leave with your data.**
11. **Experiments decide what measurement can decide.** Each is listed under "Experiments" with
    the choice it settles.

## Where things stand

**Maintenance M closed locally on 2026-11-02** and was accepted in production the same day as
release 1.7.135. The releases since, up to 1.7.178 on 16 December 2026, delivered:

- the multilingual catalogue: translated titles and descriptions with their own addresses,
  translation runs for agents with a checking pass, the review screens and readers' suggestions;
- speed: pages that start from reads carried in the page, cached signed-out catalogue reads,
  books kept in the browser, large PDFs loaded by range;
- the reader and My Library: one read panel on the item page, new reader controls, E-ink
  display, the contents tree, complete lists in My Library;
- access hardening: unpublished items reach only their editors, and members-only files go
  through the download route.

A review of the whole product in December 2026 read every file twice with different models and
checked each finding against the code. It recorded 757 findings: none critical, 13 high, 122
medium, 509 low and 113 minor. It is static analysis for the most part, so each fix brings the
test that proves it. Findings are cited by their register code, LIB-R-nnn.

| | |
| --- | --- |
| Now | Step 1, getting material in. Its three journeys are built and merged, behind a setting: folders on the server, Nextcloud and WebDAV, and S3-compatible storage, each scanned in the background, on request or by itself every day or week, reviewed as a list of works and added as drafts whose files stay where they are ([ADR-0175](docs/adr/0175-scanned-sources-links-and-reconciliation.md) to [ADR-0189](docs/adr/0189-buckets-as-sources.md), [ADR-0191](docs/adr/0191-timed-scans.md)). The guided setup, the last part of step O, is merged too ([ADR-0190](docs/adr/0190-guided-setup.md)). Released in 1.7.187 on 23 December 2026, with sources switched off until a site defines them; what is left is to use it on the maintainer's own collection. Step 2, reading apps, is in 1.7.188 and stays off until an administrator turns it on: a password for each app, the catalogue as an OPDS feed, and the place in a book shared between apps and the reader here ([ADR-0192](docs/adr/0192-reading-apps.md), [ADR-0193](docs/adr/0193-reading-position-sync.md)). Its second part, importing a list of books from a CSV, RIS or BibTeX file into the same review, is in 1.7.190 ([ADR-0194](docs/adr/0194-catalogue-files.md)). New in 1.7.192: removing a source ([ADR-0195](docs/adr/0195-removing-a-source.md)), a daily clearing of temporary previews that nothing uses, and all of step 3, storage and files. New in 1.7.193: every new upload is private, except in a library that visitors may read and whose server allows no protected folder ([ADR-0202](docs/adr/0202-uploads-are-private.md)), and all of step 4, catalogue depth: papers and chapters in the search with a page for the people they name ([ADR-0203](docs/adr/0203-contents-entries-in-search-and-the-people-they-name.md)), a record of where each file came from ([ADR-0204](docs/adr/0204-a-record-of-where-a-file-came-from.md)), Library Doctor ([ADR-0205](docs/adr/0205-library-doctor.md)), new issues of periodicals ([ADR-0206](docs/adr/0206-new-issues.md)), looking after people ([ADR-0207](docs/adr/0207-look-before-a-merge.md)), and what a contents entry is and where else the same work is printed ([ADR-0208](docs/adr/0208-what-an-entry-is.md)). New in 1.7.194: e-books and audiobooks that a program made come back, wait until somebody has looked at them, and are published with a stated right ([ADR-0209](docs/adr/0209-editions-made-by-machine.md)); recordings open in a player ([ADR-0210](docs/adr/0210-listening.md)). Released in 1.7.195: the first three parts of step 6 ([ADR-0211](docs/adr/0211-a-library-of-its-own.md)), tools with which an agent takes in a library and checks what was found ([ADR-0212](docs/adr/0212-agents-take-in-a-library.md)), and step 7: links for people without an account ([ADR-0213](docs/adr/0213-links-for-people-without-an-account.md)), comments that can be off or wait for approval, and invitations ([ADR-0214](docs/adr/0214-people-come-in-by-invitation.md)). Released in 1.7.196: moving a library to or from an ordinary WordPress site ([ADR-0218](docs/adr/0218-a-library-moves-with-its-accounts.md)). Released in 1.7.197: what each person sees in a library of one's own ([ADR-0220](docs/adr/0220-what-an-account-sees-can-be-chosen.md)), connecting assistants in the setup and the settings, and a guide to [access from elsewhere](docs/ACCESS.md). Released in 1.7.198: what the maintainer's first days with a library of one's own asked for (adding and publishing everything found at once, stars of one's own, recommendations that can be off), where an item's details and cover came from with a new lookup ([ADR-0222](docs/adr/0222-details-and-cover-from-the-page-of-an-item.md)), and the library by its folders, any of which can be made a collection ([ADR-0223](docs/adr/0223-the-library-by-its-folders.md)). Released in 1.7.199: one bar for searching, order and view above the catalogue, lists that go on while one scrolls, authors among the filters and with their number of works, the folders as a tree, more single keys in the reader, and DjVu, MOBI and AZW3 files, which can be kept and downloaded. Released in 1.7.200: these files open in the reader ([ADR-0231](docs/adr/0231-more-formats-to-read.md)), the library's name and menu share one bar, the settings are in a new order, and in a small library accounts are looked after without WordPress's administration ([ADR-0225](docs/adr/0225-accounts-looked-after-in-the-library.md)). Released in 1.7.201: books of one's own in a library that several people share, and sources that belong to somebody ([ADR-0226](docs/adr/0226-books-of-ones-own.md), [ADR-0227](docs/adr/0227-sources-that-belong-to-somebody.md)), photographs and biographies from Wikimedia and one person at the centre ([ADR-0224](docs/adr/0224-a-library-that-presents-one-person.md), [ADR-0228](docs/adr/0228-what-is-taken-from-wikimedia.md)), Google Drive as a source ([ADR-0229](docs/adr/0229-a-folder-of-google-drive-as-a-source.md)), a Nextcloud for the library's own files ([ADR-0230](docs/adr/0230-uploads-in-a-nextcloud.md)), files that agents send ([ADR-0232](docs/adr/0232-files-that-agents-send.md)), and uploading a folder ([ADR-0233](docs/adr/0233-uploading-a-folder.md)). Released in 1.7.202: notes that are spoken, written down by the reader's own device ([ADR-0234](docs/adr/0234-notes-that-are-spoken.md)) or by a server that an administrator names ([ADR-0235](docs/adr/0235-a-server-that-writes-notes-down.md)). Released in 1.7.203: notes that look as they will while they are written ([ADR-0236](docs/adr/0236-notes-look-as-they-are-written.md)), and a marker that highlights a passage by a box drawn over it, in EPUB and, since 1.7.204, in PDF and DjVu ([ADR-0237](docs/adr/0237-a-box-highlights-a-passage.md)). Released in 1.7.205: full screen on a wide screen is the same reader with more room, and the side panel can be put away with a key. Released in 1.7.206: a folder of recordings is one audiobook, with one timeline and its details from the tags ([ADR-0238](docs/adr/0238-a-folder-of-recordings-is-one-book.md)) |
| Next | That release; then parts 3 and 4 of step 6; trying step 3 with a real Google Drive and a commercial S3 provider; step 1's acceptance on the maintainer's own library |
| Supported | PHP 8.2 or later and WordPress 6.9 or later. The plugin header states the WordPress minimum since 1.7.182 (LIB-R-219). The [support matrix](docs/SUPPORT_MATRIX.md) owns the evidence. |
| Publication | All readiness decisions are closed in the [readiness inventory](docs/inventory/open-source-readiness.v1.json), RELEASE-006 included: the public release process is established and no blocker remains open. |
| Import machinery | In use for sources since step 1: the source tables, the scan stores and the job runner. They are set up only when an administrator confirms it. The code that the journeys did not use is removed; its tables stay ([ADR-0196](docs/adr/0196-retire-the-unused-import-machinery.md)). |
| File clean-up | Nothing is deleted by itself: a person deletes files that nothing uses, after a search of the site's own tables, which cannot see what is kept elsewhere ([ADR-0199](docs/adr/0199-deleting-stored-files.md)). The automatic deletion of external media stays switched off until every writer that can reference a file coordinates with retirement. |

## Order of work

| Step | Outcome | Status |
| --- | --- | --- |
| R. Remediation | The review's hot fix, its high and medium findings and its open-source blockers are fixed, with the tests that stop them coming back | Done: 1.7.183, 18 December 2026 |
| O. Public release | Carlina Library is public on GitHub, with CI, automated review and an installable release | Done: 1.7.186, 20 December 2026; the guided setup followed in 1.7.187 |
| 1. Getting material in | Folder import with draft items, then Nextcloud and S3-compatible storage read-only; the maintainer's own private research library works end to end | Released in 1.7.187 as experimental; not yet accepted |
| 2. Reading apps | OPDS 1.2 and KOReader progress sync, with a password for each app ([ADR-0192](docs/adr/0192-reading-apps.md), [ADR-0193](docs/adr/0193-reading-position-sync.md)); importing a catalogue from a file ([ADR-0194](docs/adr/0194-catalogue-files.md)) | Reading apps released in 1.7.188, switched off until an administrator turns them on; the import in 1.7.190 |
| 3. Storage and files | A list of every stored file; one storage interface; copying into the Library; deleting for good; S3 and moving files between places ([ADR-0197](docs/adr/0197-stored-files.md) to [ADR-0201](docs/adr/0201-moving-stored-files.md)) | Released in 1.7.192 |
| 4. Catalogue depth | Author authority, contribution kinds and search, provenance, periodical workflow, Library Doctor ([ADR-0203](docs/adr/0203-contents-entries-in-search-and-the-people-they-name.md) to [ADR-0208](docs/adr/0208-what-an-entry-is.md)) | Released in 1.7.193 |
| 5. Derived editions through agents | EPUBs made from scans and audiobooks attached safely, with lineage and a player; a translated book is an item of its own | Released in 1.7.194: the way back, waiting, publishing and the player ([ADR-0209](docs/adr/0209-editions-made-by-machine.md), [ADR-0210](docs/adr/0210-listening.md)) |
| 6. A library of its own | One thing to start, a browser, and a library, with WordPress as the back end: a container image, a Compose file, a small theme and an account menu; books in a folder or on a Nextcloud, read where they are | Parts 1 to 3 are released in 1.7.195, with the covers of a closed library behind its login and one command for each thing an owner does; moving a library to or from an ordinary WordPress site and a ready-made image in 1.7.196 |
| 7. Sharing | Hashed and expiring links ([ADR-0213](docs/adr/0213-links-for-people-without-an-account.md)), comments by choice, invitations ([ADR-0214](docs/adr/0214-people-come-in-by-invitation.md)) | Released in 1.7.195 |
| 8. Agents | MCP on WordPress abilities, if the trial succeeds | Later |
| 9. WordPress.org | A listing in the plugin directory | Later, after step 7 |

Low and minor findings from the review are cleared in sweeps by area, or when a feature touches
the area.

## Step R: remediation

Everything here is fixed before the repository goes public.

**Trains (17 December 2026: fewer trains).** After 1.7.180 the rest of step R goes out in
about three larger trains instead of one per area, each released as soon as it is ready (no fixed cadence) and
packed as full as is practical: (A) the remaining medium findings
and the agents block, (B) structural fixes, neutral installs, decided changes and tickets, (C) whatever low findings
and nits did not ride along, the browser harnesses and the translations of new messages. Low findings and nits in the files a builder already changes ride with that builder by default. Each builder branch gets its OpenCode review as it finishes; the
train keeps one Opus review, aimed at the seams between branches and at access. Builders run `format:check` and
`check:unused` before handing back. A high security fix still goes out alone.

| Part | Content | Status |
| --- | --- | --- |
| Hot fix | LIB-R-293, 294 and 382 (a group member or an item's owner could publish outside the group's rules), 357 (group collections follow current group management), 494 (an agent's non-boolean `dry_run` ran the real operation). A train of one. | Done: 1.7.179, 17 December 2026 |
| Next train | The other high findings: LIB-R-169 (EPUB previous and next at chapter boundaries), 208 (queries per author on the public authors list), 331 (tag edits dropped), 332 (removed structure units never deleted), 390 (a Drive image import leaves a public copy of a private image), 535 and 540 (the setup assistant cannot finish), 633 (keyboard navigation in the review editor), 775 (Make public or private in the Share dialog), 898 (plain permalinks). With them the medium findings the register lists for this train, the access ones first: 197 (staged course rows completed through the general Drive path), 207 (upload staging open to any signed-in user), 249 (a visitor sees a member's shelf as their own), 380 (audience fields outside the sharing scope), 469 (author pages list contributions in unpublished items), 658 (the checking pass skips item authority). | Done: 1.7.180, 17 December 2026 (35 findings, the 1.7.179 review follow-ups and secret links on group items for editors only) |
| Remaining medium findings | 125 after 1.7.180, grouped by area into builder surfaces; train A with the agents block. | Done: 1.7.181, 18 December 2026 (251 of the 757 findings with the low ones that rode along, 13 of them partial with the rest in train B) |
| Agents | Compact reads by default and a smaller tool list (LIB-R-495 to 498, 506, 507, 515), one actor per call (517), a rate limit per actor (520), strict input schemas. Splitting the server class (516) waits for experiment E2. | Done: 1.7.181, 18 December 2026 (MCP contract 4), except 516 |
| Structural fixes | See below. | Done: 1.7.182 and 1.7.183, 18 December 2026 |
| Neutral installs | Host styles in an adapter and consent through the storage policy (LIB-R-051, 001, 436, 734, 740); integrations shown only when available (320, 682, 381, 509, 014, 563); notifications, share-email opt-out and sign-out behaviour without BuddyPress or the host (110, 162, 174); the protected media root and file modes (391 to 393); an uninstall routine (213); WordPress 6.9 as the minimum in the plugin header (219); privacy export, erasure and deletion residue (163, 168, 212); private or stale content in public files (006, 007, 011, 422, 815, 816, 818, 820, 865). | Done: 1.7.182, 18 December 2026 (the neutral-installation rehearsal runs in the gate) |
| Decided changes | The answers to the review's open questions, listed under "Decisions". | Done: 1.7.182, 18 December 2026 |
| Tickets | #662 reader deep links through MCP; #838 the deferred caption-sync mismatch and #952 recommendation posts through MCP (the Library's side of each); #441 the icon fallback; #440 closes with LIB-R-775 and #426 with the agents part. | Done: 1.7.182, 18 December 2026 (the Library side; #838 has host follow-ups for thread C) |
| Train C | The low findings and nits that did not ride along; follow-ups from the 1.7.182 train review (lock order in unpublish and localization transitions, an exclusive upgrade lock, editors' 409 on LMS-owned items, the race fixtures' lock-wait polling); locale catalogues for the new messages (LIB-R-896); the browser harnesses. | Done: 1.7.183, 18 December 2026 (about 170 findings, ten in part, and the shared-contract fixes that came with it) |

**Structural fixes.** The review found twelve recurring patterns. These fixes remove their
causes:

- contract tests that call each REST route with the payload the application builds, and feed
  real responses to the application's validators, so the two sides cannot drift apart unseen;
- publication, visibility and access checks inside the writers, tested at service level with a
  principal who is not an editor (LIB-R-314);
- partial updates as sparse, revision-bound commands, so a field that was not sent keeps its
  value;
- one small set of input helpers (strict id, bounded string, strict boolean, UTC time) and a
  rule against unslashing REST input;
- one database-result helper that tells an error from zero rows, and one file-write helper that
  checks the byte count;
- a memo per request for readiness probes, batch loaders for lists, and a query-count check on
  the main list routes;
- every list complete or marked as cut short;
- a neutral-install test lane with BuddyPress, the host and Google absent;
- dialogs that trap focus by default, and DOM helpers that know about the shadow root;
- one unsaved-changes hook for every editor.

Lint rules for tokens, logical properties and literal strings, the shared journal plumbing, and
the splitting of very large classes follow as sweeps; a large class is split when a change
touches it.

**How it is tracked.** A fix names its finding in the commit, and a train's tag lists the
findings it closes.

**Done when** every high and medium finding is fixed or has a written disposition, the
structural tests run in the gate, and the neutral-install lane passes.

## Step O: public release

The repository becomes public so that CI and automated review can run on it. Distribution starts
on GitHub Releases; WordPress.org comes in step 9.

- **Owner decisions.** RIGHTS-001 (authority to publish, provenance, AI-assisted work),
  NOTICE-002 (licences and notices of the exact distribution), GOV-005 (security contact,
  contribution and conduct rules, trade mark terms for the organisation's names and logos; the support
  promise is one maintainer, best effort) and RELEASE-006 (tags and artefact provenance; the
  history question is settled, below) are decided; the readiness inventory records them closed.
- **The rename.** What people see becomes Carlina Library: plugin name and header, readme,
  documents, Composer package, repository (LIB-R-002, 008 to 010, 013, 508, 544, 628, 640, 735,
  843, 853). Stored and integration identifiers stay as documented compatibility names.
- **Shared contracts.** One public repository holds the contracts the Library now copies from
  the host (appearance, translation, review, equivalents), so that a public Library
  does not depend on a private source.
- **A new repository.** The public repository is new and started with one clean commit at the
  release; the earlier repository stays private as the history. At first each release train was
  exported to it as a pull request; since 20 December 2026 development happens here and the
  export is retired.
- **Its contents.** A README for outsiders, contribution, security and conduct files, the
  external services and what is sent to each, the documents an outsider needs (LIB-R-027, 417,
  503, 518, 519, 808 to 810, 812, 861), CI and CodeRabbit.
- **The release.** The plugin ZIP on GitHub Releases with checksums and an attestation, built
  from a fresh clone; the archive guards and portability fixes (LIB-R-881, 884, 888 to 890, 894);
  a fresh history scan.
- **Catalogue export.** Versioned JSON through WP-CLI and an administrator-only REST route
  (LIB-R-093). The importer follows in step 2.
- **A try-it demo** in WordPress Playground: catalogue, reader and setup.
- **The import machinery** ships as it is, labelled experimental.

**Done when** `npm run audit:open-source-release` passes and a stranger can install the release
on plain WordPress, finish setup, add a book and read it.

## Step 1: getting material in

Three journeys, each built on the one before. The design is in
[`docs/design/step-1-scanner.md`](docs/design/step-1-scanner.md) and its decisions in
[ADR-0175](docs/adr/0175-scanned-sources-links-and-reconciliation.md).

1. **A folder.** An administrator points the Library at a folder the server is allowed to read,
   reviews what was found (title, authors, language, cover, likely duplicates) and gets draft
   items to edit and publish. Metadata comes from the files, with optional lookup by ISBN or DOI.
2. **Nextcloud.** The same against a Nextcloud folder, read-only over WebDAV. The originals stay
   in Nextcloud; the Library keeps the catalogue, reading places and notes.
3. **S3-compatible storage.** The same against a bucket, read-only, last in the step.

**Accepted when** the maintainer's own research library in Nextcloud works end to end: connect,
scan, review, drafts, read, annotate, cite, and scan again after changes with nothing duplicated
and nothing lost.

Rules carried from the earlier design: only folders an administrator has allowed; never
Nextcloud's own data directory; credentials stay on the server; a source that disappears deletes
nothing; a repeated scan duplicates nothing. Experiments E1 (helpers for large folders) and E6
(the one job runner) run inside this step. Writing to Nextcloud or S3, archive extraction and
deleting originals are outside it. Files are read where they are or copied into the protected
storage; scans never publish, never delete and never rewrite an item they created.

One gate comes before any source writer or worker is registered: the source registry, the
analysis store and the journals are shown to behave correctly when a commit or a rollback fails
or throws. Done in December 2026: their tests cover a rollback that returns false or throws, and
an unconfirmed rollback blocks further writes on that instance.

The disposition of the import machinery built earlier is done: what the journeys use stays, and
the rest is removed ([ADR-0196](docs/adr/0196-retire-the-unused-import-machinery.md)). Its tables
stay in the schema; dropping them is a separate decision.

Day-to-day development moved to the public repository on 20 December 2026, ahead of this step's
acceptance, once push protection and the audits ran here, operator records lived outside the
tree and security fixes had a private route.

## Steps 2 to 8

**2. Reading apps.** An OPDS 1.2 catalogue that honours the access policy; KOReader progress
sync; catalogue import, from the exports of other programs. Experiment E3 evaluates Readium's web
toolkit as the reader engine.

**3. Storage and files.** Built: one storage interface for the server, Google Drive and an S3
bucket; a list of every stored file with what uses it; copying the files of a source into the
Library; moving files between the three places; deleting what nothing uses, by a person. Left
out on purpose until somebody needs them: Nextcloud and WebDAV as a place for uploads, choosing
a place for each item, merging equal files, and any clean-up without a person. The automatic
deletion of external media is switched on only when every writer coordinates with retirement
and both race orders pass.

**4. Catalogue depth.** Built: search across contents (#637); ingest provenance kept apart from
display metadata (#636, needed by step 5); Library Doctor as read-only diagnostics (#630); a
one-step workflow for periodical issues (#634); author authority (#632); contribution kinds and
work identity (#633). Left out until somebody needs them: partner display (#554), roles beyond
those that a contents list has, and filters and structured data by kind of entry.

**5. Derived editions through agents.** An agent takes a book from the Library, has a tool make
something new of it, and brings the result back to the right place. The agent runs the work, with
the Library's MCP server and that of the other tool; the Library starts no jobs and knows neither
tool. Built, in three parts:

1. The way back ([ADR-0209](docs/adr/0209-editions-made-by-machine.md)): one repeat-safe command
   that checks the source and the result by their hashes, and a record of which file it was made
   from, with which program, version and model, when, and for whom. It takes EPUBs and audiobooks.
2. Waiting, looking, publishing: an edition waits where only those who may edit the item see it,
   publishing asks once for each work why it may be published, and readers are told beside the
   file that a machine made it.
3. A player for audio ([ADR-0210](docs/adr/0210-listening.md)), with chapters, speed and a saved
   place. An audiobook is one M4B file with its chapters inside.

How well a scan becomes a book, or a book a recording, is tested in Carlina Documents and
Pandrator, not here (E4 and E5).

An edition stands on the page of the work it was made from; a translated book gets a page of its
own, linked with the original. Left out on purpose: making editions inside the Library, doing it
for a whole collection at once, and reading any page aloud on request.

**6. A library of its own.** For a person or a small organisation without a WordPress site: one thing
to start, a browser, and a library. WordPress supplies accounts, database and REST and is hardly
ever seen. Everything uses the same plugin ZIP and no code asks how it is installed; what differs is
settings, a theme and a start script ([ADR-0211](docs/adr/0211-a-library-of-its-own.md)). In four parts:

1. **The app's own look.** A theme that gives the application the whole window, an account menu in
   the application, and a command that upgrades the tables without the administration. It works on
   any empty WordPress, with or without containers. *Released in 1.7.195.*
2. **It runs.** An image with WordPress, the plugin, the theme and the PDF tools; a Compose file
   with a database and a worker for background jobs; settings for the address, the folders with books
   and hosts on a private network. The first start leaves out WordPress's sample content, closes what
   a private library does not need, makes the keys and switches sources on; a code from the log makes
   the first visitor the owner. Backup and restore are part of it, and a written way to update. Tried
   on the maintainer's own server beside a Nextcloud, which is also the acceptance of step 1.
   *Built ([guide](docs/CONTAINER.md)); the trial on that server comes next.*
3. **The first five minutes.** For a library of one's own, two questions and one button; a login
   page that belongs to the Library; the setup as a command and as a tool; on ordinary sites a
   notice after activation that leads to it, and the catalogue as the site's front page
   ([ADR-0215](docs/adr/0215-a-setup-in-one-go.md)). *Released in 1.7.195.*
4. **For others.** The image from the release workflow, for amd64 and arm64, attested like the ZIP
   and rebuilt for security releases of WordPress and PHP; updating, going back and moving to another
   machine as one command each ([ADR-0217](docs/adr/0217-an-image-that-follows-wordpress.md)); covers
   and other pictures of a closed library behind the login
   ([ADR-0216](docs/adr/0216-uploads-of-a-closed-library.md)). Notices of new versions on ordinary
   sites, among WordPress's own updates; moving a library between this form and an ordinary WordPress
   site, with its accounts and keys ([ADR-0218](docs/adr/0218-a-library-moves-with-its-accounts.md)).
   *Released in 1.7.195 and 1.7.196; the image is public since 28 December 2026. Limits for each account ([ADR-0220](docs/adr/0220-what-an-account-sees-can-be-chosen.md)) are released in 1.7.197.*

Between parts 2 and 3 comes a wish of its own: an assistant should be able to do all of this for a
person, from installing to checked details. So everything the Sources screens do became a tool, and an
agent can check what a scan found against the first pages of each file, in packets that the server
hands out ([ADR-0212](docs/adr/0212-agents-take-in-a-library.md), [guide](docs/WITH_AN_AGENT.md)).
Left for later: the same check for works that are already in the catalogue. The setup itself became a
tool with part 3.

Step 7 came after that, before part 3, and brought the settings for a mail server, which invitations can use.

Left out on purpose: a desktop program without containers, a single binary, SQLite (the plugin
relies on MySQL's locks), packages for each app store, and several libraries in one installation.

**7. Sharing.** *Released in 1.7.195.* A link for one person, with a name and a last day,
to a work, a collection or a list of bookmarks; only its hash is stored, it can be ended at any time,
and it opens a page of its own even in a closed library. Links from before keep working until
somebody ends them. Comments are open, wait for approval, or are off. An administrator can invite
somebody by a link that works once, with or without a mail server; where BuddyPress looks after
membership there are no invitations. Left for later: the hashing of links from before, and a choice of
who may take notes.

**8. Agents.** If experiment E2 succeeds, Library operations are registered as WordPress
abilities and the official MCP adapter carries protocol and transport, one tool family at a
time; the custom server retires at parity. E2 itself may run any time after the hot fix.

**9. WordPress.org.** A listing in the plugin directory, with its rules on the text domain,
disclosed services and bundled code.

**Later, on demand:** a request queue with direct connections to Pandrator and Carlina
Documents (with a small connection contract shared with the host, so that each product still
works alone); read-along from timed text; MARC output, then OAI-PMH; OPDS 2.0 and annotations in
the W3C format; PDF splitting inside the Library (#631); a full-text search service (E7);
durable retries for LMS and provider uploads; export of native Google documents; a detached
client; an in-app assistant; native workspaces.

## Experiments

| | Question | How | Decides |
| --- | --- | --- | --- |
| E1 | Is PHP with `find` enough for large libraries, or does a helper earn its place? | List, hash and copy 10,000, 100,000 and 1,000,000 files on local disk, a network mount, WebDAV and S3-compatible storage with PHP and `find`, with rclone, and with a small compiled helper (Rust or Go); record rates, memory and behaviour on a hung mount | Step 1. A helper is adopted only if it cuts time by a large factor on the big set or lets a substantial part of the PHP machinery go. **Decided, December 2026: PHP is enough and there is no helper.** A walk of 100,000 files took PHP 0.4 to 2.2 s, `find` 0.2 to 1.2 s and rclone 1.0 to 1.4 s, while the whole first scan of 100,000 small books took about 40 minutes with 128 MB of memory (4 to list, 30 to read, 4 to match), a third to a half of it in the database. An unchanged scan took 2.5 minutes, a page of the review list 2 s. A folder on the server may now hold 131,072 files. Not measured: a million files and a network mount; against another server the requests decide, not the language |
| E2 | Can MCP run on WordPress abilities and the official adapter? | One tool family, with Application Passwords and OAuth delegation, compared with the custom server for permissions, results and payload size | Step 8, and whether LIB-R-516 is done at all |
| E3 | Should the reader engine change? | Readium's web toolkit behind the reader adapter, on the EPUBs that trouble the present engine; saved places and notes must survive | Step 2 onwards |
| E4 | What does an audio edition cost through an agent? | Pandrator: ten EPUBs to audiobooks and five recordings to transcripts and captions, interrupted once | Whether a direct connection is worth building; whether chapter proposals beat the files' own contents. **Moved, December 2026:** a test of that tool, so it is no longer part of this plan |
| E5 | What does scan-to-EPUB and translation cost through an agent? | Carlina Documents: three scanned PDFs to EPUB and one translation, attached back with the checked command | Model calls, cost and review time per book; whether a direct connection is worth building. **Moved, December 2026:** a test of that tool, so it is no longer part of this plan |
| E6 | Which job runner? | Folder import on the durable-job store built earlier, against the translation-run tables made general | The one runner for step 1 and everything after. There is no fourth mechanism |
| E7 | Does cleaned text search better than plain extraction? | Fifty books | Only if full-text search is scheduled |

## Tickets

| Ticket | Where |
| --- | --- |
| #440, #441, #426, #662, #838, #952 | Step R |
| #632, #633, #637, #636, #634, #630, #554 | Step 4 |
| #631 | Later |
| #864 | The multilingual work has its own cross-product plan; the Library's part is delivered release by release |
| #681 | A decision on a Readium LCP pilot; outside this plan until taken |
| #442, #324 | Content work; good test material for step 1 and experiment E4 |
| #575, #425 | Other products; they would touch the reader if pursued |
| #147, #635, #910 | Closed on 17 December 2026 after checks on production |

A ticket stays open until its whole stated scope is met; a delivered part is noted on the ticket.

## Decisions

Settled, with the date where it is not 17 December 2026:

| Area | Decision |
| --- | --- |
| Name | Carlina Library. Rename what people see; keep stored and integration identifiers as documented compatibility names |
| Audience | Organisations and publishers, and the individual scholar's private research library |
| Integrations | They stay in the plugin behind availability checks. BuddyPress is a community integration for any adopter; the host is another open product. This closes the old question of a separate organisation adapter package |
| Workspaces | Native workspaces are deferred; BuddyPress groups and named sharing cover collaboration |
| Import | Folder import with draft items. The machinery built earlier stays in the repository and the ZIP, labelled experimental |
| Distribution | GitHub Releases first; WordPress.org after Nextcloud support |
| Public repository | A new repository started from one clean commit; the earlier one stays private as the history. Trains were exported to it as pull requests at first; development moved here on 20 December 2026 |
| Shared contracts | One public repository; the source of the shared contracts stays private for now |
| Processors | Through agents and MCP first; direct connections later. A connection shared with the host must leave each product able to work alone |
| Derived editions | Not published until the basis for making them is recorded on the item: public domain, own rights, or permission. Readers see the basis, and beside the file that a machine made it. Whoever may edit the item may publish, by hand or through an agent (26 December 2026) |
| Agents | MCP on WordPress abilities if E2 succeeds; one actor per call, tested with no signed-in WordPress user; a rate limit per actor of about 120 calls a minute, adjustable |
| Reading data | Bookmark lists are private unless the member chose public |
| Groups | A group collection follows current group management; its author keeps special rights only on personal collections; detaching a collection from its group needs group authority |
| Translation | Text written by a model and handed in through an agent is published without a "written by". Staff may mark texts reviewed through an agent; the queue and exports show how a text was reviewed, and nothing public presents it as reviewed by a person. A kind-scoped editor may delegate work of that kind: the change is made in the shared review contract first, then copied in. Finished runs can be deleted by an owner or administrator; a retention period is optional and off by default |
| Comments | Deleting a comment that has replies keeps the replies and leaves a "removed" placeholder. A new decision record supersedes the subtree deletion in ADR-0093 |
| Deletion | `DELETE` on an item refuses `force=false` with 501 |
| Setup | A previewed or planned adoption with nothing applied can be abandoned |
| MARC | A separate later feature; the mapping editor and the Auto-Title Template control stay hidden until something uses them |
| Languages | The organisational installation keeps its six language prefixes and en-GB; a neutral install takes its English variant from the WordPress locale; the prefix list is derived from settings only when an adopter needs that |
| Sharing mail | An opt-out for installs without BuddyPress |
| Export | Catalogue export before the public release; the importer after |
| Course documents | Files uploaded for LMS courses are stored privately whatever the request says |
| Interoperability | Ordered by what clients use: export, OPDS 1.2, KOReader sync, import. RO-Crate is dropped |
| Documents | Plain language. A new decision record only for a public contract, the data model or a security boundary |
| Public interaction (direction) | Explicit publication, anonymous reading only, no anonymous comments or uploads, `noindex` until enabled; settled in step 7 |

Open: the text domain when the plugin goes to
WordPress.org; #681; and the choices that experiments E1 to E6 settle.

## How the work is done

A change ends at a branch that has passed its checks and is merged to `main`. Production
receives merged work as release trains; a hot fix travels alone. A change that alters stored
data is a migration and is rehearsed on a development installation first, with its numbers and
its rollback in the tag.

Builders run light checks: lint, types, unit and targeted tests. The full suites and the browser
steps run once per train. A change to documents only runs the documentation contracts and the
public-documentation audit.

A change to access is tested for each kind of person it can affect: anonymous, signed-in
non-member, named recipient, group member, owner, editor, administrator, and the holder of an
expired or revoked link. A change that touches an integration passes the host compatibility
checks as well as the neutral-install lane; the organisational installation's behaviour is a gate on every
release that could affect it.

## Earlier numbering

Decision records, tests and code comments use the numbering of the previous plan. This table
says where each part went.

| Earlier phase or tranche | State | Now |
| --- | --- | --- |
| M. Maintenance and legacy retirement | Done | Closed on 2026-11-02 under ADR-0073 |
| 0. Semantics and compatibility harness | Done | [`docs/PHASE0_CLOSURE.md`](docs/PHASE0_CLOSURE.md) |
| 1. Identity, capabilities, and policy | Done | [`docs/PHASE1_CLOSURE.md`](docs/PHASE1_CLOSURE.md) |
| 2. Setup and open-source baseline | Setup done | Publication (P2-07) is step O |
| 3. Sources, local/Nextcloud scan, and durable jobs | Foundations built, never run | Steps 1 and 3; LMS and provider durability (P3-13 to P3-16) is Later |
| 4. Container and neutral standalone alpha | Container built | Step 6; the first public release is step O and no longer waits for a container |
| 5. Workspaces, sharing, and publishing | Sharing built | Step 7; native workspaces are Later |
| 6. S3 and remote-storage expansion | S3 built | Step 3; writing to WebDAV and to a remote trash is left out until somebody needs it |
| 7. Optional detached client | Not started | Later |
| 8. Commands, MCP, and assistant groundwork | Partly done | Step R (agents) and step 8 |
| D1 to D3: commands, filters, collection previews | Done | |
| D4: authors and contributions | Done | Step 4 |
| D5: provenance, periodicals, Library Doctor | Done | Step 4 |
| D6: PDF decomposition | Not started | Later |
| LOC-02: translation runs | Done in 1.7.138, extended since | |
| Speed and reading 1.2 to 1.9 | Done by 1.7.156 | |
| Reader and My Library R0 to R4 | Done in 1.7.174 to 1.7.177 | |

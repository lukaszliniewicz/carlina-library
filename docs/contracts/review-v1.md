# Translation review contract v1

Revision 7, 18 December 2026. This directory is the canonical text, helper,
shapes, fixtures and shared interface parts for reviewing translations by hand
in the site platform, the library plugin and the community and course plugin.
Where the plan it implements differs from this file on a name or a shape, this
file holds.

Products vendor byte-identical copies (section 12). The site platform is not a
runtime dependency of the library plugin or the community and course plugin:
each copy works alone. On a site that runs all three, the must-use site
platform loads first, so its copy of the helper is the one every product calls.

## 1. Parts

| Path | What | Who copies it |
| --- | --- | --- |
| `class-translation-review-v1.php` | The grants helper: grants in user meta, `can()`, the provider reader, the person rule | site platform, library plugin, community and course plugin |
| `schemas/review-v1.schema.json` | Every request and response shape as JSON Schema (2020-12 subset, section 11) | library plugin, community and course plugin, theme (tests only) |
| `examples/*.json` | One valid example of each shape | the same (tests only) |
| `fixtures/grants-cases.json` | Cases for `can()` | library plugin, community and course plugin (tests only) |
| `fixtures/conformance-cases.json` | Valid and invalid values for the validators | the same (tests only) |
| `conformance/class-translation-review-conformance-v1.php` | A dependency-free validator for the schema subset, in PHP | library plugin, community and course plugin (tests only) |
| `conformance/validator.mjs` | The same validator in JavaScript | theme, library plugin, community and course plugin (tests only) |
| `ui/review.css`, `ui/passage-editor.js`, `ui/review.pot`, `ui/languages/*.po` | The shared interface parts (section 13) | theme, library plugin, community and course plugin |
| `ui/anatomy.md`, `ui/reference/*.png` | The page anatomy and reference screenshots | nobody (canonical only) |
| `vendor.mjs`, `manifest.json` | Vendoring and its hashes | every product, as `scripts/review-vendor.mjs` |

## 2. Identifiers

- **Language**: a BCP 47 tag, normalised as the translation contract does
  (primary subtag lower case, script title case, region upper case), at most 35
  characters. Matching is exact: a grant for `pt` does not cover `pt-BR`. The
  host installation serves `pl`, `de`, `nl`, `hu`, `ja` and `hi`.
- **Owner**: the product that holds the text, `^[a-z][a-z0-9_-]{0,31}$`. The
  owners are `site` (the site platform), `library` (the library plugin) and
  `network` (the community and course plugin).
- **Kind**: a kind of content within an owner, `^[a-z][a-z0-9_]{0,31}$`. Each
  owner declares its kinds when it registers (section 6). The host
  installation's: `site` has `page`, `post`, `resource`, `site_text`; `library`
  has `item`; `network` has `activity`, `event`, `course`, `session`,
  `subtitle`. A subtitle item's ref is
  `subtitle.<source track id>`, its `within` names its `session.<id>` and its
  `course.<id>`, and it registers with `opens: editor` (section 7.3).
- **Ref**: one thing in one owner, `<kind>.<id>`, matching
  `^[a-z][a-z0-9_]{0,31}\.[A-Za-z0-9_-]{1,64}$`. The part before the dot is the
  thing's kind. Owners mint refs; clients treat them as opaque and send them as
  they came. Every character is safe in a URL path without encoding. A ref may
  name a container that is not itself reviewed (`collection.12` in the library
  plugin).
- **Within**: the refs of whatever contains an item, which only its owner knows:
  the collections of an item in the library plugin, a session's course, an
  attachment's session and course. At most 32, each a ref of the same owner.
- **Item descriptor**: what the helper is asked about:
  `{ "language", "owner", "kind", "ref", "within" }`. `ref` must start with
  `kind` followed by a dot. Any invalid field makes every answer `false`.
- **Person**: `{ "id": int >= 1, "name": string }`, the WordPress display name.
- **Times**: UTC, `YYYY-MM-DDTHH:MM:SSZ`. **Dates** (a due date): `YYYY-MM-DD`
  in the site's time zone; a due date ends at the end of that day there.

## 3. Grants

### 3.1 Storage

One user meta row per user, key `iarf_translation_review_grants`, single value,
a JSON string:

```json
{ "v": 1, "grants": [ { "id": "g3f9a1c2b7e04", "language": "pl", "role": "reviewer", "scope": {}, "expires_at": null, "granted_by": 1, "granted_at": "2026-12-08T20:00:00Z", "assignment": null, "note": "" } ] }
```

At most 200 entries a user. The helper reads, validates and writes this row;
nothing else writes it. Writes hold a MySQL named lock
`iarf_review_grants_<user_id>` (`GET_LOCK`, five seconds), read the row from the
database with the user's meta cache cleared, change it and write it back, so
two writes for one user never lose an entry. A lock not obtained is the error
`review_grant_busy`.

### 3.2 An entry

| Field | Type | Rule |
| --- | --- | --- |
| `id` | string | `^g[a-f0-9]{12}$`, made by the helper |
| `language` | string | normalised tag (section 2) |
| `role` | string | `reviewer` or `editor` |
| `scope` | object | one of four shapes, below |
| `expires_at` | time or null | the entry is ignored from that instant |
| `granted_by` | int | the user who gave it, 0 for the system |
| `granted_at` | time | |
| `granted_via` | string | `person` or `agent` (section 3.6): from the owner's call, set by the helper as it sets `id`, `granted_by` and `granted_at`, never taken from the entry it is given; an entry stored without it reads as `person` |
| `assignment` | int or null | the assignment whose taking made this entry |
| `note` | string | at most 500 characters, plain text, may be empty |

Scope shapes, the only four:

| Shape | Value | Covers |
| --- | --- | --- |
| Everything in the language | `{}` | every item |
| One product | `{ "owner": "library" }` | items of that owner |
| One kind of content | `{ "owner": "network", "kind": "course" }` | items of that owner and kind |
| Named things | `{ "owner": "site", "refs": [ "page.42", "page.43" ] }` | items whose `ref`, or any of whose `within`, is in `refs` |

`kind` and `refs` never appear together; `refs` holds 1 to 200 unique refs of
that owner. A ref of a container covers what it contains: `course.74` covers
`session.310` when the session's `within` names `course.74`. A kind covers what
lies within things of that kind in the same way: `{ "owner": "network", "kind":
"course" }` covers a session whose `within` names a ref of kind `course` (the
part before the dot). An owner names in `within` only containers whose
membership staff alone decide: a collection in the library plugin that
members can add to is not one, since a grant on it would reach whatever a
member puts in it.

Unknown fields in a stored entry or envelope are kept on rewrite and ignored on
read, so a later revision can add a field that only describes. A field that
would narrow what an entry gives comes only with a higher envelope version: an
envelope whose `v` is above the copy's gives nothing on read and refuses every
write (`review_grant_newer`), so an older copy fails closed. A write takes only
the fields of this section from its caller and refuses any other
(`review_grant_invalid`). Routes answer an entry with its
known fields only (`grant_entry` allows no others). An entry whose known fields are
invalid is ignored on read (it gives nothing) and dropped on the next write. An
entry past `expires_at` is ignored at that moment and dropped on the next
write: safety never waits for a scheduled job.

### 3.3 Entries made by taking work

An entry with `assignment` set is valid only while the ledger says that
assignment is live for that user. The ledger declares itself on the filter
`iarf_translation_review_ledger`:

```php
add_filter( 'iarf_translation_review_ledger', fn( $ledger ) => array(
	'version' => 1,
	'live'    => static fn( int $assignment_id, int $user_id ): bool => /* taken or handed_in, assignee is the user */,
) );
```

A ledger declares itself when its plugin loads, before anything asks `can()`.
The helper applies the filter inside `try`; once a ledger is declared it caches
the ledger and its answers for the request, and until then it asks the filter
again on each call, so an early `can()` never fixes "no ledger" for the rest of
the request. A ledger that changes a piece's state within a request calls
`IARF_Translation_Review_V1::reset_request_cache()`. A throwing or malformed
ledger counts as present with nothing live. With no ledger (a product on its
own), every entry with `assignment` set is ignored on read. A write drops such
an entry only when a ledger of version 1 or later answers false for it, never
because the ledger is absent, malformed or throwing. The site platform
declares a ledger whose `live` answers from its pieces (section 11), so the
host installation never counts as "no ledger" and its reviewers change text
only in what they have taken (plan, decision 3). Assignment entries
carry `expires_at: null`: the ledger's state decides, so an entry can never
outlive its assignment, even if the cleanup that removes it never runs.

### 3.4 What each role may do

The helper's actions are `view`, `take`, `save`, `confirm`, `submit`,
`publish`, `accept` and `suggest`. An item is *covered* by an entry when the entry is valid
now, its language equals the item's and its scope covers the item.

| Action | An editor entry covering the item | A reviewer entry covering the item |
| --- | --- | --- |
| `view` | yes | yes |
| `take` | yes, unless the entry has `assignment` | yes, unless the entry has `assignment` |
| `save`, `confirm`, `submit` | yes | only if the entry has `assignment`, or there is no ledger |
| `publish`, `accept` | yes | never |
| `suggest` | any signed-in person | any signed-in person |

`suggest` is the exception: `can()` answers true for any signed-in user on a
valid item whose language is not the English (its primary subtag is not `en`),
whether or not an entry covers it, and false for user 0. A grant neither gives
nor takes away suggesting. The owner's own rule decides the rest of
`can.suggest` on an item (section 7.6): the public page, live text, and a kind
that opens in the editor.

So on a site that runs all three, a reviewer with a language-wide entry reads
and takes, and changes text only inside what they have taken; on a product on
its own, where nobody can take, a reviewer's entry is where they work. An
editor entry made by taking (staff gave a piece to someone who publishes
directly) makes that person an editor for those items only.

`can()` knows nothing of staff. Every owner first applies its own staff rule
(the site platform: `edit_others_posts`; the library plugin: its editors and
administrators; the community and course plugin: `manage_options`, and a
course's managers for that course), then asks
the helper. Staff may do whatever an editor may, and use the agent route
(section 3.7). Neither role widens what a
member may read: the owner's own visibility rule applies first, on every
request.

### 3.5 Who may give a role

Staff give and withdraw both roles, any scope. An editor whose entry has no
`assignment` may give a `reviewer` entry in that entry's language whose scope
lies within that entry's scope (`{}` contains every scope; `{owner}` contains
`{owner}`, `{owner, kind}` and `{owner, refs}` of that owner; `{owner, kind}`
contains only itself; `{owner, refs}` contains `{owner, refs}` whose refs are a
subset), and may withdraw reviewer entries they could have given. An editor's
gift ends no later than the editor's own entry. Giving an entry equal to an
existing one in language, role, scope and assignment replaces that entry's
`expires_at` and `note`, which is how an end date is moved or removed. Nobody
else gives anything. The ledger gives and removes assignment entries itself.

### 3.6 A person, or an agent

An act is **a person's** when it comes from a browser session that person is
driving: a REST request authenticated by the WordPress login cookie, with a REST
nonce that verifies, for the user the cookie names. Concretely,
`is_person_request()` is true only when all of these hold:
`wp_is_serving_rest_request()`; `$GLOBALS['wp_rest_auth_cookie']` is `true`;
`wp_validate_auth_cookie( '', 'logged_in' )` returns the current user's id (so a
request whose cookies were removed, as wp-mcp-connect's native dispatch removes
them, is not a person's, whatever happened earlier in the request);
`wp_verify_nonce()` accepts the `X-WP-Nonce` header, or `_wpnonce`, for the
action `wp_rest`; `$GLOBALS['wp_rest_application_password_uuid']` is empty; and
the request has no `Authorization` header with a value (nor the `PHP_AUTH_USER`
some servers set from one in its place; an empty one, which nginx passes for every
request when it forwards the header with `fastcgi_param`, is no credential). Outside REST it is false: an owner's own non-REST
screen, if it has one, decides from its own nonce check, in its own code. Every other act (an application password, a
token, the MCP bridge, WP-CLI, a scheduled job) is **through an agent**.

Whatever staff may do, they may do either way: whatever an administrator can
do, through any interface, their agent can do as well (decision 16 of the
plan), limited only by the scopes the credential carries. Holders of a role who
are not staff act only as themselves: through an agent their acts are refused
with `review_requires_person`.

The acts that record a person: `mark_reviewed`, `submit`, `accept`, `return`,
`publish` with `as: person`, `confirm` (section 7.7), `take_back`, history restore,
suggestions and their decisions, and every grant and assignment write. Each
records which way it came (`via`: `person` or `agent`), decided by the owner
from the request as it arrives, never from anything the request says about
itself, and people read an agent's as "Luke (through an agent)". Otherwise an
act through an agent counts as that person's: a confirmation or acceptance
through an agent makes the item `reviewed`, and its text a person's version
(section 3.7).

Creating a suggestion is a person's act (section 7.6): staff through an agent
may create one, recorded as `by_via: agent` on the suggestion; anyone else
through an agent is refused `review_requires_person`. The MCP tool offers no
creation action (section 7.8), so in practice a reader suggests from their
browser, as a person.

No server can tell an agent driving a person's signed-in browser from the
person, so an act can be recorded as a person's when an agent did it, never the
other way. Agents use their own credential, so that the record says what
happened; that is a rule for agents, not code.

### 3.7 The agent route

Most translations are made, checked and published by agents through MCP, on
staff's instruction (decision 14 of the plan), and nothing in this contract
stands in their way. A **staff** credential of any kind (a browser session, an
application password, an OAuth token) may, with no grant and no assignment:

- read everything section 7 offers;
- `save` passages;
- `publish` with `as: model`, where the owner's own condition for a model's
  publication holds (on the website, the language's model publication grant;
  otherwise `review_model_publication_not_granted`);
- `check`: record that a second model read the live text against the English,
  with a note and the keys of the passages it doubts;
- `withdraw`;
- `discard` a working text that is a model's;
- and every act that records a person, marked as through an agent (section 3.6).

Text that comes through an agent is **a model's**, whoever's instruction it
follows: a `save` through an agent is `written_as: model`, and every `publish`
with `as: model` is a model's. A model's write never records a person:
its working text is `written_as: model`, and the version it publishes has mode
`model`, `written_by` null and `accepted_by` null, with the account whose
credential was used as `published_by` (on whose instruction it went live).

**A person's version** is the latest published version a person wrote,
accepted or confirmed, and a working text that is `written_as: person`. A
passage of the live text is **a person's passage** when its text is that
version's text for its key and its English has not changed since: the current
fingerprint equals the one stored with that version for the key, or the
version stored none (a missing fingerprint counts as unchanged, so the rule
fails closed). Every other passage, including one whose English changed, is a
model's to write. Four rules keep the two routes apart, and the owner applies
them to the result of a write, never only to its request:

1. A model's write is refused with `review_person_version_present`, its
   `data.passages` naming the keys concerned (reason `person_passage`), unless the request says
   `replace_person_version: true`, when it would change a person's working
   text; leave the live text, after a `publish`, with a person's passage whose
   text is no longer the person's (so saving retranslations first and
   publishing them after does not get round it); or `withdraw` a live text that
   holds a person's passage. A person's published version stays in the history
   either way; a person's working text replaced with `replace_person_version`
   is gone, which is why it takes those words.
2. A model's `publish` lays its passages over the live text (over the working
   text only when that is a model's) and must change the text of at least one
   passage: one that changes none is refused (`review_invalid_request`,
   `fields: passages`), so an empty publication cannot turn a `reviewed` item
   into `to_review`. The result goes live with mode `model` and the item is
   `to_review`; the person's passages it kept stay protected by rule 1, being
   still the person's text against the same English.
3. A model's publication leaves a person's working text where it is, so an
   agent may publish an item someone has taken. A person's working text records
   which passages the person changed (those whose text differed from the live
   text when they saved them), and stores with it, for each passage the person
   first changed, a fingerprint of the live text as it was then (the passage's
   baseline, section 7.4). When the live text changes under it, the
   passages they did not change follow the new live text, and the ones they
   changed are shown against it, placed by fingerprint as after any change of
   the English; a changed passage whose current live text no longer has its
   baseline fingerprint carries `live_changed` in the item read (a passage the
   person did not change never does). A person's later hand-in therefore never reverts a model's
   correction they did not touch.
4. `submit` stays a person's act. A translation run that ends `review`
   (translation contract, revision 4) marks the item as waiting for a person
   through the owner's own state; the item is then `submitted` with
   `handed_in.by` null and `handed_in.worker` set, worded "Handed in by a
   model".

Owners' translation runs follow rules 1 to 3; the translation contract's
revision 4 ("A person's work") uses these definitions.

Each owner offers this route as one MCP tool (section 7.8). Its translation
runs stay as they are.

## 4. The helper

`class-translation-review-v1.php` defines one final class,
`IARF_Translation_Review_V1`, guarded by `class_exists(..., false)`, and exactly
two functions, each guarded by `function_exists`. Later revisions add methods to
the class, never functions, because on a shared install the first copy loaded
defines the class and a newer copy's functions would call an older class.

```php
iarf_translation_review_ready_v1( int $revision = 1, array $methods = array() ): bool
iarf_translation_review_can_v1( int $user_id, string $action, array $item ): bool
```

`ready()` is true when the class exists, its `REVISION` is at least `$revision`
and every name in `$methods` is a public static method of it. An owner calls it
with the methods it uses before registering its routes or its provider; when it
is false the owner answers `review_unavailable` and registers no provider, so
an older copy loaded first is noticed, not called. `can()` delegates to
`IARF_Translation_Review_V1::can()` after `ready()`.

The class name `IARF_Translation_Review_V1`, the functions
`iarf_translation_review_ready_v1()` and `iarf_translation_review_can_v1()`, and
the hooks `iarf_translation_review_providers`, `iarf_translation_review_ledger`,
`iarf_translation_review_item_changed`, `iarf_translation_assignment_changed`
and `iarf_translation_assignment_due` are compatibility names, kept by the
owner's decision of 17 December 2026: persisted and integration identifiers,
including hooks, filters and class names, are not renamed, while what people
see is. A product on a neutral installation uses these same names.

Constants: `REVISION = 7`, `META_KEY`, `MAX_GRANTS = 200`, `ROLES`, `ACTIONS`,
`STATES`, `FLAGS`, `FILTERS`, `INTENTS`, `PUBLISH_AS`, `RESULTS`, `PASSAGE_REASONS`,
`ERRORS` (code to HTTP status, section 9), `ASSIGNMENT_STATES`,
`ASSIGNMENT_EVENTS`, `FEATURES`.

Public static methods. "Now" is an optional Unix time for tests; it defaults
to `time()`.

| Method | Returns |
| --- | --- |
| `normalize_language( string $tag ): ?string` | the normalised tag, or null |
| `valid_ref( string $ref ): bool`, `ref_kind( string $ref ): ?string` | |
| `item( array $item ): ?array` | the normalised descriptor, or null |
| `entry( array $entry ): ?array` | a normalised entry for writing (no `id` needed), or null |
| `grants( int $user_id, ?int $now = null ): array` | the user's valid entries now |
| `covers( array $entry, array $item ): bool` | whether a valid entry's language and scope cover a valid item (section 3.2), ignoring time and the ledger; false for anything invalid |
| `can( int $user_id, string $action, array $item, ?int $now = null ): bool` | section 3.4 |
| `role( int $user_id, string $language, ?string $owner = null, ?int $now = null ): ?string` | `editor`, `reviewer` or null: the strongest role the user holds in the language, over entries whose scope could touch the owner when given |
| `languages( int $user_id, ?int $now = null ): array` | language => strongest role |
| `scopes( int $user_id, string $language, string $owner, ?int $now = null ): array` | `{ "all": bool, "kinds": string[], "refs": string[], "work_refs": string[] }` for building queries: `all` when an entry covers every item of the owner, `kinds` covered whole, `refs` named, `work_refs` the subset where the user may `save` |
| `add( int $user_id, array $entry, int $actor_id, string $via = 'agent' ): array\|WP_Error` | the stored entry with its new `id`; `$via` is `person` only when the owner has seen `is_person_request()` true, so a caller that does not say claims nothing |
| `withdraw( int $user_id, string $grant_id ): bool\|WP_Error` | false when not found |
| `withdraw_assignment( int $user_id, int $assignment_id ): int\|WP_Error` | entries removed |
| `prune( int $user_id, ?int $now = null ): int\|WP_Error` | expired, invalid and dead-assignment entries removed |
| `holders( string $language, ?string $role = null, ?int $now = null ): array` | `[ { "user_id", "entries": [...] } ]` for users with valid entries in the language (and role), sorted by user id |
| `can_give( int $actor_id, array $entry, bool $actor_is_staff, ?int $now = null ): bool` | section 3.5 |
| `is_person_request(): bool` | section 3.6 |
| `providers( int $min_version = 1 ): array` | section 6 |
| `ledger(): ?array` | the validated ledger declaration; null when none is declared; for a malformed or throwing one, a declaration of version 0 whose `live` always answers false (so it never counts as "no ledger") |

`add()` refuses an invalid entry (`review_grant_invalid`), a 201st entry
(`review_grant_limit`) and an entry identical to a valid one in language, role,
scope and assignment (it replaces that entry's `expires_at` and `note` instead,
section 3.5). It prunes while it
writes. It does not check who may give: the caller does, with `can_give()`.

The helper calls only these WordPress functions: `apply_filters`,
`get_current_user_id`, `get_user_meta`, `update_user_meta`, `wp_cache_delete`,
`wp_is_serving_rest_request`, `wp_json_encode`, `wp_slash`,
`wp_validate_auth_cookie` and `wp_verify_nonce`. Besides them it uses the
`WP_Error` class; `$wpdb` (`prepare`, `get_var`, `get_results` and `usermeta`) for
the named lock and the holders query; the globals
`$GLOBALS['wp_rest_auth_cookie']` and
`$GLOBALS['wp_rest_application_password_uuid']`; and the request values
`$_SERVER['HTTP_X_WP_NONCE']`, `$_REQUEST['_wpnonce']`,
`$_SERVER['HTTP_AUTHORIZATION']`, `$_SERVER['REDIRECT_HTTP_AUTHORIZATION']` and
`$_SERVER['PHP_AUTH_USER']`.
Meta writes are unslashed by WordPress, so the JSON is slashed first. It sends
nothing, schedules nothing and writes no other storage. `tests/helper.test.php`
compares this paragraph with the code.

## 5. Items, states and flags

One item in one language has one **state**:

| State | Meaning | Word |
| --- | --- | --- |
| `missing` | nothing live in this language | Not translated |
| `to_review` | live, published by a model, not yet confirmed by a person | To review |
| `reviewed` | live, and a person wrote, accepted or confirmed the live text | Reviewed |

and **flags**:

| Flag | Meaning | Word |
| --- | --- | --- |
| `source_changed` | the English changed since the live text (or, with nothing live, the working text) was made | English changed |
| `has_draft` | a saved working text differs from the live text | Draft |
| `submitted` | a reviewer, or a translation run ending `review`, handed in corrections that wait for an editor | Handed in |
| `waiting` | a publication or acceptance the owner accepted and has not yet applied | Waiting to be applied |
| `unsupported` | the owner cannot translate this source yet, so there is nothing to open here (section 7.2) | Not translatable yet |

and a count of open suggestions. A live text may also carry a **machine
check**, `{ "at": time, "by": person, "worker": string or null, "note": string, "doubts": [ key, ... ] }`:
a second model (`worker`, the label it gave for itself, as in the translation
contract's revision 4) read it against the English on that person's
instruction, doubting the passages whose keys it lists (0 to 200). It belongs to the live
version it was recorded on, so the next publication clears it unless that
publication records its own. Its words are "Checked by a second model".

A `waiting` item's publication or acceptance is accepted by its owner and not
yet applied (section 7.4). The item reads as read-only, its text shown as
published: in the item read (section 7.3) `working` holds the queued text,
`live` the current live text, `flags.has_draft` is false and `state` is as it
was before the publication, with the `waiting` flag added; it appears under
the `waiting` filter as well as under its state's filter. Its `waiting`
object (section 7.3) says when it was accepted (`since`) and whether the owner
is sending it now (`sending`). Notices about a waiting publication are the
owner's; this contract names only the flag, the `queued` result and the
`take_back` intent.

Revision 5's new fields are optional in the schema, so an answer written to
revision 4 or earlier stays valid. Its defaults, where a field is absent, are:
`flags.waiting` and a summary's `counts.waiting`, false and 0; an item's
`media` and `waiting`, null; `can.take_back`, false; a passage's `start_ms`
and `end_ms`, null, and its `live_changed`, false; and no `passages` in an
intent response, meaning nothing was left unapplied. An owner answering to
revision 5 sends the fields anyway: passage times and `live_changed` on every
kind (null and false where it has no times), `waiting` on rows and items,
`media` on the item read, and `can.take_back`.

Revision 6's new fields are likewise optional, with these defaults where they
are absent: `flags.unsupported`, false, and no `note` on a row or item. An
owner answering to revision 6 sends `flags.unsupported` on rows and items,
and a `note` on a row whose flag is true. An answer written to revision 5 or
earlier stays valid, and a revision 5 consumer keeps working: it does not
know the flag, and shows such a row like any other missing one, which is why
an owner lists sources it cannot translate only once every consumer that
shows its rows has re-vendored revision 6 (the theme, the library plugin and
the community and course plugin).

Queue **filters** are `all`, `missing`,
`to_review`, `reviewed` (by state), `source_changed`, `has_draft`, `submitted`,
`waiting` (by flag) and `suggestions` (at least one open). A row with
`flags.unsupported` true appears under `missing` and `all` only, in no other
filter. Owners map their own states:
the site platform's `published_mode` and `working_status` (`in_review` is
`submitted`), the library plugin's `in_review`, the course workspace's review
request.

## 6. Registration

An owner present on an install declares itself on the filter
`iarf_translation_review_providers`, which receives and returns a list:

| Key | Type | Rule |
| --- | --- | --- |
| `id` | string | the owner (section 2), unique |
| `label` | string | for people, in the request's interface language, 1 to 60 characters |
| `version` | int | the registration's own version (below), >= 1 |
| `rest_base` | string | relative to `rest_url()`, `^[a-z0-9-]+/v[0-9]+(/[a-z0-9-]+)*$`, for example `iarf-site-localisation/v1/review` |
| `kinds` | list | 1 to 16 of `{ "kind", "label", "opens" }`, `opens` is `editor` (reviewed through these routes) or `link` (reviewed elsewhere, such as courses in the course workspace) |
| `features` | list | subset of `history`, `suggestions`, `waiting` (an owner that can queue a publication declares `waiting`) |
| `rows` | callable | `rows( string $language, array $refs, int $user_id ): array`, ref => item row (section 7.2) for each of up to 200 refs that exist and the user may view; others are absent |

`version` versions this registration shape alone, not the contract revision:
it is 1 through revisions 2 to 6, because the shape above has not changed, and
it rises only when the shape changes. Which contract revision an owner answers
is settled by readiness (section 4: `iarf_translation_review_ready_v1( N, ... )`)
and by the `features` it declares, never by this number.

`waiting` in `features` (declared here in registration and in the summary of
section 7.1) tells a client that the owner may queue. There is no client
signal: negotiation is a deployment order, and an owner serves a kind that
queues only after every consumer that shows its items has re-vendored
revision 5 (the theme, the library plugin and the community and course
plugin).

`IARF_Translation_Review_V1::providers( $min_version )` applies the filter in
`try`, keeps a list only, validates every entry, skips a malformed or throwing
one, drops those whose registration version is below `$min_version`, skips a
second entry with an id already kept, and returns the rest sorted by `id`
(without changing `rows`). On a product on its own nothing needs to read the
filter: its screen calls its own base.

## 7. Routes every owner answers

Relative to the owner's `rest_base`. Every route needs a signed-in user
(`review_not_signed_in`). `language` is required wherever it appears. Every
response object carries `"contract": 1`.

Who may read: staff of that owner, and anyone holding a valid entry in the
language whose scope could touch the owner. A holder whose entries there are
all named-things scopes sees only the items they name (and what those
contain). Items outside the owner's visibility rule are never listed, and asking
for one answers `review_not_found`, as for a ref that does not exist. The
passages read, suggestion creation and a reader's own suggestions in section
7.6 follow that section's rule instead, not this paragraph.

### 7.1 `GET summary`

Counts for each language the caller may read, per kind.

```json
{
  "contract": 1,
  "owner": "site",
  "label": "Website",
  "features": [ "history" ],
  "languages": [
    {
      "language": "pl",
      "role": "editor",
      "kinds": [
        { "kind": "page", "label": "Pages", "opens": "editor", "total": 150,
          "counts": { "missing": 0, "to_review": 120, "reviewed": 30, "source_changed": 4, "has_draft": 2, "submitted": 1, "suggestions": 0, "waiting": 0 } }
      ]
    }
  ]
}
```

`role` is `staff`, `editor` or `reviewer`, the strongest the caller holds there.
`missing`, `to_review` and `reviewed` add up to `total`; unsupported rows
(section 7.2) are counted in no state and not in `total` either. The other counts are
items with that flag, and `suggestions` counts items with at least one open
suggestion, once per item however many open suggestions it has, as the other
counts count items once each. Owners count with queries, never by loading every source.

### 7.2 `GET items`

One page of the queue. Arguments: `language`; `filter` (default `all`);
`kind`; `search` (at most 100 characters, matched against both titles);
`within` (one ref: only items it contains); `refs` (comma-separated, at most
100: only these, in this order, and `page` is then 1); `orderby` `title`
(default, by English title) or `updated` (English most recently changed first);
`page` (from 1); `per_page` (1 to 50, default 25).

```json
{ "contract": 1, "owner": "site", "language": "pl", "page": 1, "per_page": 25, "total": 134, "items": [ { "...": "item row" } ] }
```

An **item row**:

| Field | Type | |
| --- | --- | --- |
| `ref`, `kind` | string | |
| `title` | string or null | the translated title, null when there is none |
| `source_title` | string | the English title |
| `state` | string | section 5 |
| `flags` | object | `source_changed`, `has_draft`, `submitted`, `waiting`, `unsupported`, all booleans (section 5) |
| `note` | string | why a source with `flags.unsupported` cannot be translated yet, in the requester's language, at most 200 characters; absent otherwise |
| `suggestion_count` | int | open suggestions |
| `revision` | int | the item's revision in this language (section 7.3) |
| `live` | object or null | `{ "mode": "model"\|"review", "version": int, "published_at": time, "published_by": person or null, "worker": string or null, "reviewed_by": person or null, "reviewed_at": time or null }`, null when nothing is live. `published_by` is the account that published it (for a model's, on whose instruction); `worker` the model's label, when one was given; `reviewed_by` the person who wrote, accepted or confirmed it, and `reviewed_via` (`person` or `agent`, null with `reviewed_by`) which way that came (section 3.6); `version` the live version's id (at least 1), which `check` names (section 7.4) and `GET items/{ref}/history` lists |
| `machine_checked` | object or null | the live text's machine check (section 5), null when there is none |
| `urls` | object | `{ "source": url or null, "translation": url or null }`, the public addresses, null where there is none (menus, labels) |
| `within` | list | `{ "ref", "label" }` of what contains it, outermost first, at most 32 |
| `opens` | string | `editor` or `link` |
| `open_url` | url or null | where to review it when `opens` is `link` |
| `updated_at` | time or null | when the working or live text last changed |

Building a row never analyses a source: owners keep what a row needs in
columns or read it in one query per page. A row carries the `waiting` flag,
but no `media` and no `waiting` object: those are on the item read alone
(section 7.3).

A row with `flags.unsupported` true is a source the owner cannot translate
yet: its `state` is `missing`, its `opens` is `link` and its `open_url` is
the source's own edit screen, and its `note` says why in plain words. It
appears under the `missing` and `all` filters only (section 5), and no
summary count counts it (section 7.1). There is nothing to open in the
review screens: the item read answers one refusal instead (section 7.3).

### 7.3 `GET items/{ref}`

Arguments: `language`; optional `filter` and `kind`, which only decide `next`;
optional `passages` (`all`, the default; `changed`, those whose English changed
or that have no translation; `doubted`, those the live text's machine check
doubts) and `from` and `limit` (1 to 200), which page the passages in reading
order. A page of several hundred passages is read in pages: an agent's tool
output has a ceiling. The item row's fields, and:

| Field | Type | |
| --- | --- | --- |
| `language`, `dir` | string | the translation's tag and direction (`ltr`, `rtl`) |
| `source_language` | string | `en` on the host installation |
| `source_hash` | string | 64 hex characters, the English as it is now |
| `revision` | int | the item's revision in this language: it rises whenever the working text, the live text or the hand-in changes, and may rise on other changes, but never on a `check` (so an agent's check does not turn a person's next save into a conflict); 0 when nothing exists |
| `passages` | list | in reading order, below: those `passages`, `from` and `limit` chose |
| `passages_total` | int | how many passages that choice matches |
| `written_by` | person or null | who saved the working text last; null when that was a model's write or there is none |
| `written_as` | string or null | `person` or `model`: whose the working text is; null when there is none |
| `handed_in` | object or null | `{ "by": person or null, "via": "person"\|"agent", "worker": string or null, "at": time, "note": string }` while `submitted`; `by` null, `via` `agent` and `worker` set when a translation run handed it in (section 3.7, rule 4) |
| `returned` | object or null | `{ "by": person, "via": "person"\|"agent", "at": time, "note": string }`, the last send-back while it still applies |
| `suggestions` | list | the open suggestions (section 7.6), at most 100, oldest first |
| `media` | object or null | `{ "kind": "youtube"|"video"|"audio", "youtube_id": string or null, "src": string or null, "offset_ms": int }`, null where the item has no recording: `youtube_id` is set exactly when `kind` is `youtube` (pattern `^[A-Za-z0-9_-]{11}$`) and `src` exactly otherwise, a same-origin absolute path (it starts with one `/`, never `//`, and carries no scheme, host, backslash, control character (U+0000 to U+0020, U+007F to U+009F) or U+2028, U+2029 or U+202A to U+202E, at most 2,048 characters); `offset_ms` is the recording time, in milliseconds, of the passage clock's zero and may be negative, so a passage time on the recording is its passage time plus `offset_ms`. Served only to a caller whose `can.view` for the item is true, agents included; the URL in `src` must itself be served only to such callers, or be unguessable and short-lived. Clients resolve `src` against their own origin and refuse a result on another origin |
| `waiting` | object or null | `{ "since": time, "sending": boolean }` while the item has the `waiting` flag, null otherwise: `since` is when the owner accepted the publication or acceptance, and `sending` is true while the owner is applying it. While it is set, `working` holds the queued text, `live` the current live text, `has_draft` is false and `state` is as before the publication (section 5) |
| `can` | object | booleans `view`, `take`, `save`, `confirm`, `submit`, `publish` (as a person), `publish_model`, `check`, `accept`, `return`, `restore`, `withdraw`, `discard`, `suggest`, `take_back` for the caller, after staff, grants, state, the person rule and, for `publish_model`, the owner's model publication condition. `save` and `publish_model` do not count the `replace_person_version` rule: a refusal names it |
| `next` | object or null | `{ "ref", "title" }`, the next item in the same filter and kind |

`can.suggest` follows rule 1 of section 7.6: the helper answers the signed-in
and not-English parts, and the owner adds the public page, the live text and
the kind that opens in the editor.

`can.take_back` is the owner's to answer, not the helper's (it is no helper
action): section 7.4 says who may take a waiting publication back. A waiting
item answers `can` with every write intent false (`save`, `confirm`, `submit`,
`publish`, `publish_model`, `check`, `accept`, `return`, `restore`, `withdraw`
and `discard`) except `take_back`, which is true only where section 7.4 allows
it and the item is not being sent. Waiting by itself does not change `view`,
`take` or `suggest`.

An unsupported item (section 7.2) is not read at all: this route answers
409 `review_unsupported_source`, with the row's `note` in `data.note` (and as
the message), so a caller who followed a queue row there learns why there is
nothing to open.

A **passage**:

| Field | Type | |
| --- | --- | --- |
| `key` | string | the owner's own key, `^[A-Za-z0-9_.:-]{1,191}$` |
| `label` | string | its name for people: "Title", "Paragraph 3", "Menu: About us, History" |
| `context` | string or null | a hint: "Under the heading Venue" |
| `format` | string | `plain` (one line, no markup), `text` (lines, no markup) or `html` (fixed tags and attributes, text between them free) |
| `line_breaks` | int or null | when set, the translation must have exactly this many line breaks |
| `source` | string | the English |
| `working` | string or null | the saved working text |
| `live` | string or null | the live text |
| `fingerprint` | string | `^[a-f0-9]{16,64}$`, the owner's hash of the English passage (format, text, line breaks) |
| `source_changed` | bool | this passage's English changed since its translation was made, where the owner can tell; otherwise false |
| `start_ms`, `end_ms` | int or null | the passage's times on the item's passage clock, each an integer from 0 or null: both are set or both are null, `start_ms` does not exceed `end_ms`, and both are null where the owner has no times (section 5 on the absent-field default) |
| `live_changed` | bool | true ("Changed meanwhile") when the person changed this passage in their working text and the current live text no longer has the fingerprint stored with that working text from when they first changed it (its baseline, section 7.4): at apply time the passage is then not applied, and in an ordinary working text it shows against the new live text (section 3.7, rule 3). A passage the person did not change never carries it; otherwise false (sections 7.4 and 8) |

The schema subset of section 12 cannot compare two number fields, so
`start_ms` not exceeding `end_ms` (like the summary counts adding to `total`)
is the owner's rule to keep and a client's to assume, not a validator's to prove.

### 7.4 `POST items/{ref}`

```json
{ "language": "pl", "intent": "save", "source_hash": "…", "revision": 7,
  "passages": [ { "key": "block:0.2:1", "fingerprint": "…", "text": "…" } ],
  "note": "" }
```

Every body has `language`, `intent` and `source_hash`, and `revision`, except
`check`, which has `version` (the live version's id) in its place: a check is
bound to the text it read, so a person's save meanwhile does not refuse it. The
others:

| Field | For | Rule |
| --- | --- | --- |
| `passages` | `save`, `submit`, `publish`, `accept` | only the passages the caller changed (at most 500, each `text` at most 65,536 characters; the body at most 1 MiB) |
| `note` | `submit`, `return`, `check`; optional elsewhere | at most 2,000 characters, plain text |
| `as` | `publish`, required | `person` or `model` |
| `check` | `publish` with `as: model`, optional | `{ "note", "doubts" }`: this publication is itself the second model's pass, recorded as the new live version's machine check |
| `doubts` | `check` | 0 to 200 unique keys of current passages |
| `replace_person_version` | `save`, `publish` with `as: model`, `withdraw` | boolean, default false (section 3.7) |
| `version` | `check` | the live version's id |
| `worker` | a model's `save`, `publish` and `check`, optional | the model's label, `^[A-Za-z0-9][A-Za-z0-9 ._:/()+-]{0,79}$`, kept with the publication facts and the machine check |

A person's passages are laid over the working text, or the live text when there
is none; a model's as section 3.7 says.

| Intent | Who | Needs | Does | Result |
| --- | --- | --- | --- | --- |
| `save` | helper `save`; or staff through the agent route | at least one passage; not `waiting`; not `submitted` unless the caller may `accept`; a model's not over a person's working text | stores the working text as a draft, `written_as` the caller's kind | `saved` |
| `mark_reviewed` | helper `confirm`, a person | not `waiting`; live text, `source_changed` false, no working text that differs from it; no passages | records the caller as the live text's reviewer | `confirmed` |
| `submit` | helper `submit`, a person | not `waiting`; a working text after the passages are laid over, differing from the live text | saves and hands in | `handed_in` |
| `publish`, `as: person` | helper `publish`, a person | not `waiting`; not `submitted` by someone else | saves, then publishes with mode `review`: written by whoever wrote the working text (null when a model's), accepted by the caller; where the owner accepts but cannot apply yet, `queued` instead (below) | `published` or `queued` |
| `publish`, `as: model` | staff, any credential, and the owner's model publication condition | not `waiting`; rules 1 and 2 of section 3.7 | lays the passages over, publishes with mode `model`, keeps a person's working text; with `check`, records it on the new version; where the owner accepts but cannot apply yet, `queued` instead (below) | `published` or `queued` |
| `check` | staff, any credential | not `waiting`; `version` is the live version | records the machine check on that version: a second model read every passage of it against the English | `checked` |
| `accept` | helper `accept`, a person | `submitted`, not `waiting` | saves the editor's own changes if any, then publishes with mode `review`; written by the reviewer who handed it in, accepted by the caller; where the owner accepts but cannot apply yet, `queued` instead and the item keeps `submitted` as well as gaining `waiting` (below) | `accepted` or `queued` |
| `return` | helper `accept`, a person | `submitted`, not `waiting`; `note` of 1 to 2,000 characters | ends the hand-in, keeps the working text for its writer, records the note | `returned` |
| `withdraw` | staff, any credential | not `waiting`; live text; rule 1 of section 3.7 | takes the translation off the site; the text is kept as an earlier version | `withdrawn` |
| `discard` | helper `save`, a person, for their own working text or a model's; staff, any credential, for a model's | not `waiting`; a working text; not `submitted` unless the caller may `accept` | deletes the working text, so a stray draft never blocks "Looks right" | `discarded` |
| `take_back` | the person who published it, or the editor who accepted it, as a person (section 3.6); staff, any credential (the only takers of a queued model publication, and the only takers once the publication's piece has ended, section 11) | `waiting`, and not being sent | cancels the queued application and clears `waiting`: a person's publication returns to the publisher's working text, an accepted text returns to the accepting editor's working text and the item is `submitted` again, and a model's queued publication is discarded with nothing returned, a person's working text kept by rule 3 of section 3.7 untouched; after the piece has ended the text goes instead to the working text of the language's editors (staff where there are none), attributed to the person who wrote it, never to a person who no longer holds the item | `saved` |

Every intent checks `source_hash` and `revision` (or `version`) first, subject
to the waiting order below (`review_waiting` comes before those checks on a
waiting item). A refusal
writes nothing: `review_passages_invalid` refuses the whole request and lists
every refused passage. Owners record, for each
published version, how it went live (`model` or `review`), who wrote it, who
accepted it, which account published it, and its machine check; a person's act
never comes from an agent (section 3.6).

**Queued publications.** An owner that cannot apply a publication straight
away (for example, while the subtitle service is offline) may still
accept a `publish` or an `accept`, after every check it can do itself, store
the text and the queued application, and answer 200 with result `queued`. The
item gains the `waiting` flag, `waiting.since` is when it was accepted and
`waiting.sending` is false until the owner starts applying it, then true. The
item is read-only as section 5 says, and `can` answers as section 7.3 says. A
`queued` answer carries no `passages`, and no history version exists until the
application is applied in full or in part (section 7.5). With the queued
application the owner keeps, for each passage the person changed, the
fingerprint of the live text from when they first changed it (its baseline:
the one stored with the working text, taken now for a passage first changed
in this request).

Moving a queued entry to sending and a `take_back` are one compare-and-swap:
exactly one of them wins. An attempt that fails or is abandoned sets
`sending` back to false. The move to sending does not change the item's
`revision`, so a client that tries `take_back` meanwhile sees
`review_being_applied`, not a conflict. A `publish` or `accept` resent
identically (the same intent, passages and `source_hash`, and the `revision`
the item had when it was queued, which the owner keeps with the queued entry)
while that same publication still waits, as after a lost response,
answers 200 `queued` again and stores no second entry.

The owner fires the item hook with `queued` (section 10). When it later
applies the publication, in full or in part, it fires `published` or
`accepted` (the context carrying the original act's time, section 10) and
clears `waiting` and, for an accept, `submitted`. When it applies nothing,
because every changed passage's live text has moved from its baseline, the
person's text goes back as their working text under the passages paragraph
below, `waiting` clears, and the hook fires `saved`: that counts as activity
and moves no piece (section 10.1). If the publication's piece has ended
meanwhile, passages that come back become the working text of the language's
editors (staff where there are none), with a notice to them and attributed to
the person who wrote them (section 11). Notices to the person are the
owner's (section 5).

**Waiting items take no writes.** Every write intent except `take_back`
(`save`, `mark_reviewed`, `submit`, `publish`, `check`, `accept`, `return`,
`withdraw`, `discard`, and a history `restore` in section 7.5) on a waiting
item answers 409 `review_waiting`, with the item as it now is (its `can`
showing `take_back`): the one exception is the resent identical `publish` or
`accept` above, which answers `queued` again. Only `take_back` acts on a
waiting item. The order on a waiting item is the one under taking a
publication back below.

**Partial application.** Applying a publication passage by passage against
the live text is not a merge: a passage the person changed goes in only where
the current live text still has its baseline fingerprint (above); where it
has moved, the passage is not applied. A `published` or `accepted` answer may
therefore carry `passages` (the refused-passage list of section 8) for those
not applied, each with reason `live_changed`, the person's text echoed and
`placed` as section 8 says. On a publication those passages stay in the
person's working text, the next item read marks each `live_changed` (a
passage the person did not change never carries it), the item keeps
`has_draft`, and the person decides each one; the rest are live. On an
acceptance the hook fires `accepted` (so the reviewer's piece may finish,
section 10.1): the item leaves `submitted`, and the passages not applied
become the working text of the editor who accepted, marked `live_changed`.
Where an owner applies a publication at once in the request and can apply
none of the passages sent, it refuses the whole request with
`review_conflict` (409) and the same passages instead of a partial success.
A queued application that later applies in part or not at all puts the
passages not applied back in the same way (the publisher's or accepting
editor's working text, or the language's editors' where its piece has ended,
above), and the owner tells the person.

**Taking a publication back.** Refusals on a waiting item come in this order:
authorisation first; then a `publish` or `accept` identical to the queued one
answers 200 `queued` (above); then, for `take_back` while sending,
`review_being_applied`; then `review_waiting` for any other write, before
`review_conflict` and `review_source_changed`; then the rest. So a caller who
is neither the publisher nor the acceptor (nor, for a queued model
publication or after its piece has ended, staff), acting through an agent
where a person is required, is refused as authorisation answers (403
`review_forbidden` or `review_requires_person`); a caller authorised while
the item is being sent is refused 409 `review_being_applied`; and an
authorised caller on an item that is not waiting is refused 409
`review_not_waiting`. Sending and taking back are the one compare-and-swap
of the queued paragraph above. An owner which never queues answers
`take_back` with `review_not_waiting` for every authorised caller.

On success, a person's publication returns to the publisher's working text;
an accepted text (the reviewer's hand-in with the editor's changes) returns
to the editor who accepted it and the item is `submitted` again; and a queued
model publication, taken back by staff only, is discarded with nothing
returned, a person's working text kept by rule 3 of section 3.7 untouched.
After the publication's piece has ended, the text goes instead to the working
text of the language's editors (staff where there are none), attributed to
the person who wrote it, never to a person who no longer holds the item.

Success, 200:

```json
{ "contract": 1, "result": "saved", "item": { "...": "the item as GET items/{ref} returns it, without passages" } }
```

The item comes back without `passages` (and `passages_total` 0): the caller has
the text it sent, and reads the rest with `GET items/{ref}` when it needs it.
`queued` and a partial `published` or `accepted` are successes in this shape,
the second with its `passages` beside `item`.

### 7.5 History (feature `history`)

- `GET items/{ref}/history?language=` → `{ "contract": 1, "versions": [ version, ... ] }`,
  newest first, at most 50. A **version**: `{ "id": int, "published_at": time,
  "mode": "model"|"review", "written_by": person or null, "accepted_by":
  person or null, "accepted_via": "person"|"agent"|null (null with
  `accepted_by`), "published_by": person or null, "machine_checked": object or
  null, "source_hash": string, "current": bool }`. `current` marks the live
  one. Readable by whoever may read the item.
- `GET items/{ref}/history/{id}?language=` → `{ "contract": 1, "version": { ...,
  "passages": [ { "key", "label", "format", "text" } ] } }`.
- `POST items/{ref}/history/{id}/restore` with `{ "language", "revision" }`:
  helper action `publish`. It loads that version into the working text as a
  draft, placed by fingerprint against the English as it is now, and returns
  `{ "contract": 1, "result": "restored", "item": ... }`. The editor then
  publishes it through `POST items/{ref}`. On a waiting item it answers 409
  `review_waiting`, like every write except `take_back` (section 7.4).

### 7.6 Suggestions (feature `suggestions`, TR-30)

A suggestion is a reader's proposed text for one passage. A suggestion never
changes a translation by itself: an editor loads its text into the editor and
publishes it through section 7.4, and deciding it is always a separate act.

**Who may suggest.** Any signed-in person who may read the item's public page
in that language, where the item has live text in the language (its state is
not `missing`), on an item kind that opens in the editor (`opens: editor`;
`link` kinds such as courses and sessions never), and never on the English.
Each owner says what "may read the public page" means for its content
(published and public). This one rule decides the passages read below,
creation, and `can.suggest` on an item. The helper's `suggest` action (section
3.4) answers true for any signed-in person on a valid, non-English item: the
owner's visibility rule is the gate, not a grant. An item the caller cannot
see publicly (unpublished, private, or an unknown ref) answers
`review_not_found` (404), so nothing reveals whether it exists.
`review_forbidden` (403) is used only where nothing is secret: on the
English, on a `link` kind, or on an item with no live text in that language.
An item with no public page of its own in that language (menus and labels
such as `site_text`) therefore cannot take a suggestion: the passages read
and creation answer 403 for it, while listing suggestions may still name it.
A page with no ref of its own (the front page, the posts page) has nothing to
name here and answers 404 as an unknown ref does.

- `GET suggestions/passages?ref=&language=`: for anyone allowed by the rule
  above, so a plain reader can learn the keys and fingerprints their form
  needs. Answers `suggestion_passages`:
  `{ "contract": 1, "ref", "kind", "title", "language", "dir", "passages": [
  { "key", "label", "context", "format", "line_breaks", "english", "text",
  "fingerprint", "live_fingerprint" } ] }`, each passage a
  `suggestion_passage`. `dir`, `context` and `line_breaks` have the same
  meaning as in the item read (section 7.3), so the form's editor can refuse
  or allow Enter exactly as the workbench's does. This read is not paged: it
  returns every passage of the item, in reading order, and the form filters
  them in the browser. Only the live text is given (`text` is null where a
  passage has no live text): never a draft, and never who wrote what. Each
  `fingerprint` is the same one the item read gives for that passage
  (section 7.3), the fingerprint of the English passage: only a change to
  the English changes it, never a change to a translation. Each
  `live_fingerprint` is a hash of its live text (null where there is none),
  computed the way the owner fingerprints text elsewhere (section 7.3's
  fingerprint, applied to the live text), so the form can send it back and
  the owner can tell whether the live text has moved since. A passage with
  no live text may still be suggested on: the reader sees the English and
  offers a translation for it, sending `live_fingerprint: null` back.
- `POST suggestions` with a `suggestion_request`
  (`{ "language", "ref", "key", "fingerprint", "live_fingerprint", "text",
  "note" }`, `note` optional; `live_fingerprint` is the one the passages
  read gave, null where the passage had no live text): a person's act
  (section 3.6). Answers 201 with
  `suggestion_response`. The owner checks, in this order:
  1. signed in (401 `review_not_signed_in`, section 7);
  2. the rule above: 404 `review_not_found` where the item cannot be seen
     publicly or the ref is unknown, 403 `review_forbidden` on the English, a
     `link` kind, an item with no live text in the language, or an item with
     no public page of its own in that language;
  3. the `key`: an unknown key is 422 `review_passages_invalid`, that passage
     refused as `unknown_passage`;
  4. the fingerprints: the owner recomputes both current fingerprints, the
     English passage's (section 7.3) and the live text's, and never trusts
     the client's. 409 `review_passage_changed` fires when either differs
     from the one sent: the English fingerprint differs when the English
     changed, and the live fingerprint differs when the live text changed
     since the reader read the passages (an editor published meanwhile), so
     a suggestion made against stale live text cannot undo that publish
     through "Use this". Its `data.passage` is the whole current
     `suggestion_passage` entry, so the form can redraw the passage (new
     English, new live text and both fingerprints) without another read,
     with the reader's text kept (section 8: typed text is never dropped).
     `moved` and `placed` (section 8) do not apply to suggestions, and
     `placed` is null on every suggestion refusal: the key
     names the passage, an unknown key is always `unknown_passage`, and a
     changed English or live text under a known key is this 409, never a
     placed text;
  5. the text and note: `text` follows the passage's format exactly as a
     saved passage would (the owner's existing passage validation in section
     8: `plain` and `text` without markup, `html` with the English's own tags
     only), is at most 10,000 code points, is not empty, and is not identical
     to the live text. Each text refusal is 422 `review_passages_invalid`
     with a per-passage reason (`empty`, `too_long`, `not_plain`,
     `markup_changed`, `line_breaks`, `same_as_live` for text identical to
     the live text, and the rest of section 8). A `note` over 2,000 code
     points is 400 `review_invalid_request` with `fields: ["note"]`; notes
     are plain text, as in section 7.4, and a note left out is stored as "".
     Both `same_as_live` and the duplicate test below compare normalised
     text, the same normalisation the owner applies to a saved passage
     (section 8);
  6. a duplicate: the same person, on the same passage, sending identical
     (normalised) text while an earlier suggestion of theirs is still open
     gets 200 with that existing suggestion, not a second one. It creates
     nothing and does not count towards the rate limit;
  7. the rate limits: at most five open suggestions by one person on one
     passage of an item in one language, and 20 creations per person per
     owner in any rolling hour, counted from the owner's own suggestions
     table; a sixth open suggestion on the passage, and the 21st creation in
     the hour, get 429 `review_rate_limited`. Refusals create nothing and do
     not count either, and a duplicate answered at step 6 counts towards
     neither;
  8. create: 201 with the new suggestion. Its stored `text` keeps the
     10,000 code-point cap the schema gives the stored shape, and it keeps
     `base_text`, the live text the suggestion was made against.
- `GET suggestions?language=&ref=&state=&page=&per_page=`: answers
  `suggestions_list`, oldest first. `state` defaults to `open` and is `open`,
  `applied` or `declined`; there is no "all states" option, on purpose: a
  caller asks for one state at a time, so a page never mixes decided
  suggestions into the open work. `page` defaults to 1 and `per_page` to 20
  (1 to 50); outside those bounds is `review_invalid_request` (400, its
  `fields` naming the argument). With `ref`, a caller who may view the item
  (staff, or an entry covering it) sees all its suggestions in that state,
  and anyone else sees only their own; a reader with no role gets
  `review_not_found` for a ref that is unknown or whose item is no longer
  public, as under the rule above. Without
  `ref` it lists the caller's scope in that language: what their grants, or
  their staff role, covers, as the helper's `scopes()` gives it; a reader with
  no role sees only their own suggestions. A caller who cannot view the item
  in the review screens sees `state` on their own suggestions, with or
  without `ref`, and `decided_by`, `decided_via`, `decided_at` and
  `decided_note` all null on them.
- `POST suggestions/{id}` (`{id}` is numeric, so it cannot collide with
  `GET suggestions/passages`) with a `suggestion_decision`
  (`{ "state": "applied"|"declined", "note" }`, `note` optional): by whoever
  may publish or accept the item, editors and staff in scope; a reviewer may
  not, however their entry was made. Staff may decide through an agent,
  recorded in `decided_via`; a non-staff editor acting through an agent is
  refused `review_requires_person` (section 3.6). A `state` other than
  `applied` or `declined` (`open` included) is 400 `review_invalid_request`
  with `fields: ["state"]`, on REST and MCP alike, and a `note` over 2,000
  code points is the same refusal with `fields: ["note"]`. Answers 200 with
  the decided `suggestion_response`. The decision is one conditional update
  (only a row still `open` changes), so two deciders cannot both succeed.
  Deciding sets `decided_by`, `decided_via`, `decided_at` and `decided_note`
  (the note sent, or "" when none was). Deciding an already decided
  suggestion is 409 `review_suggestion_decided`, even with the same state,
  whose `data.suggestion` is that decided suggestion; a client that gets
  this answer with `data.suggestion.state` equal to the state it sent treats
  the decision as done. An unknown id is 404 `review_not_found`, as is an id
  on an item the caller may not view in the review screens: that includes a
  caller who can read the page publicly but cannot view the item there, and
  an item that has since been unpublished and so is no longer served to the
  caller there. Both decisions, `applied` and `declined`, answer 404 in
  those cases, exactly as for an unknown id, so an editor cannot dismiss a
  suggestion (by declining it) while its item is gone; it becomes decidable
  again if the item is served again. A caller who may view the item but may
  not decide it is refused `review_forbidden` (403). "Use this" in a screen
  only loads the text into the editor; the decision stays a separate act,
  which the screen may send right after a successful publish of that
  passage.

A **suggestion**: `{ "id", "language", "ref", "kind", "key", "fingerprint",
"text", "note", "state": "open"|"applied"|"declined", "by": person,
"by_via": "person"|"agent", "at": time, "decided_by": person or null,
"decided_via": "person"|"agent"|null, "decided_at": time or null,
"decided_note": string or null, "base_text": string or null }`.
`decided_note` is null while the suggestion is open. `base_text` is the live
text the suggestion was made against (null where the passage had none): an
editor's screen marks the suggestion against it, and can say the page
changed after this was suggested when the live text has since moved on. A
suggestion whose author account has been deleted keeps `by` with that
author's id and an empty display name.
Readers get no reply: there is no notification, and no reader screen shows
who decided or the decision note (the state itself is as the listing above
says). The decision note is for the record. Screens show reader text and
notes as text, never as HTML, even on a passage whose format is `html`, and
agents treat them as untrusted input. Agents may
create suggestions only through a person's own authority, like
any act (section 3.6): `by_via` and `decided_via` record which way each act
came.

Counts and the filter are as sections 5 and 7.2 say: a row's
`suggestion_count` is its open suggestions, an item's `suggestions` at most
the first 100 open ones, oldest first, while `suggestion_count` and the
summary stay true however many there are, and the summary's
`counts.suggestions` counts items with at least one open suggestion, once
per item. A provider declares the `suggestions` feature only when all
of the above works: the passages read, creation with its refusals, the
idempotent resend and the rate limits, listing, deciding, the counts, the
filter, the item embedding (at most 100) and `can.suggest`.

### 7.7 `POST confirm`

"Looks right" for several ticked rows at once, for text an editor has already
read elsewhere. A person's act.

```json
{ "language": "pl", "items": [ { "ref": "page.42", "revision": 3 } ] }
```

1 to 50 unique refs (a ref sent twice is `review_invalid_request` with `fields:
items`, which the schema cannot say). Each is treated as `mark_reviewed` with that revision,
on its own: one refusal does not stop the others. A waiting item is skipped
and named in its per-item result with `review_waiting` (section 7.4). Answers 200:

```json
{ "contract": 1, "language": "pl", "results": [
  { "ref": "page.42", "result": "confirmed" },
  { "ref": "page.43", "error": { "code": "review_conflict", "message": "…" } } ] }
```

in the order sent. Each confirmed item fires the item hook (section 10).

### 7.8 The MCP tool

Each owner offers the agent route (section 3.7) as one MCP tool beside its run
tool, named like it with `review` in place of `runs`: the site platform's
`iarf_site_translation_review`, the library plugin's
`library_translation_review`, the community and course plugin's
`network_translation_review`. It is listed only to staff, and only while the
owner is ready. Its arguments are one flat object (`mcp_arguments` in
the schema): `action` and every argument below, each action taking only its
own, which the owner checks. There is no top-level `oneOf`, which some tool
interfaces refuse. A host that limits the size of a tool's schema may be
given a looser schema of the same arguments, as long as the owner's routes
check every type, pattern and limit. Owners with grant routes (section 11.3)
offer `people`, `grants`, `grant` and `withdraw_grant` as a second tool, named
with `roles` in place of `review` (the site platform's
`iarf_site_translation_roles`), with its own guide, since a host may limit a
tool's actions (the site's MCP host takes 16). Both tools' arguments are
`mcp_arguments` objects, each tool taking
only its own actions.

| `action` | Route | Arguments |
| --- | --- | --- |
| `summary` | `GET summary` | |
| `items` | `GET items` | `language`, and optionally `filter`, `kind`, `search`, `within`, `refs` (a list, not a string), `orderby`, `page`, `per_page` |
| `item` | `GET items/{ref}` | `ref`, `language`, optional `filter`, `kind`, `passages`, `from`, `limit` |
| `save` | `POST items/{ref}`, `intent: save` | `ref`, `language`, `source_hash`, `revision`, `passages`, optional `note`, `replace_person_version`, `worker` |
| `publish` | `POST items/{ref}`, `intent: publish`, `as` | as `save`, plus optional `check` and `as` (`model`, the default, or `person`) |
| `check` | `POST items/{ref}`, `intent: check` | `ref`, `language`, `source_hash`, `version`, `doubts`, optional `note`, `worker` |
| `withdraw` | `POST items/{ref}`, `intent: withdraw` | `ref`, `language`, `source_hash`, `revision`, optional `replace_person_version` |
| `discard` | `POST items/{ref}`, `intent: discard` | `ref`, `language`, `source_hash`, `revision` |
| `history` | `GET items/{ref}/history` | `ref`, `language` (owners with `history`) |
| `version` | `GET items/{ref}/history/{id}` | `ref`, `language`, `version_id` |
| `confirm` | `POST items/{ref}`, `intent: mark_reviewed` | `ref`, `language`, `source_hash`, `revision` |
| `accept` | `POST items/{ref}`, `intent: accept` | `ref`, `language`, `source_hash`, `revision`, optional `passages`, `note` |
| `return` | `POST items/{ref}`, `intent: return` | `ref`, `language`, `source_hash`, `revision`, `note` |
| `restore` | `POST items/{ref}/history/{id}/restore` | `ref`, `language`, `version_id`, `revision` (owners with `history`) |
| `people` | `GET people` | `search` (owners with grant routes, section 11.3) |
| `grants` | `GET grants` | optional `language`, `page`, `per_page` (owners with grant routes) |
| `grant` | `POST grants` | `user_id`, `language`, `role`, `scope`, optional `expires_at`, `note` (owners with grant routes) |
| `withdraw_grant` | `POST grants/{user_id}/{grant_id}/withdraw` | `user_id`, `grant_id` (owners with grant routes) |
| `suggestions` | `GET suggestions` | `language`, and optionally `ref`, `state`, `page`, `per_page` (owners with `suggestions`) |
| `decide_suggestion` | `POST suggestions/{id}` (numeric id) | `suggestion_id`, `state` (`applied` or `declined`), optional `note` (owners with `suggestions`) |
| `take_back` | `POST items/{ref}`, `intent: take_back` | `ref`, `language`, `source_hash`, `revision`, optional `note` (owners whose items can wait) |

A publication through the tool is a model's unless it says `as: person`.
`publish` with `as: person`, `confirm`, `accept`, `return`, `restore`,
`decide_suggestion`, `take_back` by staff and the
grant actions through either tool are the staff member's own acts, marked as
through an agent (section 3.6). Creating a suggestion is not offered through
either tool: it stays a person's act in the browser (sections 3.6 and 7.6).
The `suggestions` and `decide_suggestion` actions belong to each owner's
review tool named above (`iarf_site_translation_review`,
`library_translation_review`, `network_translation_review`), not to a
separate tool. An owner adds them to its tool when it builds the routes; the
site platform's `MCP_ACTIONS` gains them when TR-30b builds them there, not in
this revision. So "publish it, and mark it reviewed" is `publish`
with `as: person` (or `publish` and then `confirm`); a restored draft, which is
the restorer's, goes live with `publish` and `as: person` and no `passages`.
Passages sent through the tool are still a model's text: published `as: person`,
the version reads as a model's text accepted by the staff member, through an
agent. Each
action asks for the scopes the route it names asks for (the site platform's
run tool uses `site.translate`), and its answer is that route's body, valid
against the same `$defs`, or its refusal. Its guide gives the everyday loop:
`items` with `filter: missing` or `to_review`, then `item` (for a long page, with
`passages: changed` and pages of 100), then `publish` with every
passage translated or corrected and a `check` when a second model has read it;
or `save`, and a second pass that reads the item and publishes it with its
`check`.

## 8. Refusals

Refusals are WordPress REST errors:
`{ "code": "...", "message": "...", "data": { "status": int, ... } }`.
`message` is for people, in the request's interface language; clients show
their own words for known codes. Where a refusal concerns an item the caller may
read, `data.item` is the item as it is now, without `passages`. Where it concerns passages,
`data.passages` lists `{ "key", "reason", "text", "placed" }`: the key as sent,
the reason, the caller's text exactly as sent (null where it sent none for that
key, as in a withdrawal), and the key of the current
passage with the same fingerprint (or null; on a suggestion refusal it is
always null, section 7.6). The same list shape, without the refusal, is the
`passages` of a partial `published` or `accepted` answer (section 7.4).
**Typed text is never dropped**: a
client keeps every passage the server returns and shows it where `placed` says,
or beside the passage it was typed for.

**What a passage may hold** is the translation contract's rule (revision 4,
"Checking a returned text"), so the shared editor's text is accepted alike by
every owner: `unit_problem()` for the passage's format and, for `html`,
`markup_problem()` against the English. Their reasons map to these: `control`
to `invalid_text`, `empty` to `empty`, `markup` and `entity` to `not_plain`,
`skeleton` to `markup_changed`, `too_long` to `too_long`. An owner may
normalise white space (trim a passage; collapse runs of spaces in `plain`) but
refuses beyond these only what its own rendering needs (the site platform's
line breaks, shortcodes and embeds), each with a reason of its own in
`data.passages`, and an `html` passage whose link or emphasis is left empty
where the English has words in it (`empty`).

Passage reasons: `markup_changed` (tags or attributes differ from the English),
`not_plain` (markup in a `plain` or `text` passage), `line_breaks`, `empty` (blank
where the English is not), `too_long`, `invalid_text` (control characters),
`unknown_passage` (no such key and no passage with that fingerprint),
`source_changed` (this passage's English changed since the caller loaded it),
`moved` (not a fault: the English moved and `placed` says where the text
belongs now), `person_passage` (a person's passage or working text that a model's
write would change, section 3.7), `same_as_live` (a suggestion whose text is
identical to the live text, section 7.6), `live_changed` (the person's text for
this passage was not applied because the live text no longer has the baseline
fingerprint stored when they first changed it, section 7.4).

## 9. Error codes

| Code | Status | When | `data` beyond `status` |
| --- | --- | --- | --- |
| `review_not_signed_in` | 401 | no user | |
| `review_forbidden` | 403 | the caller may not do this | `item` when readable |
| `review_requires_person` | 403 | a write without a browser session | |
| `review_not_found` | 404 | no such ref, or not readable by the caller | |
| `review_language_unknown` | 400 | not a language this owner serves | |
| `review_invalid_request` | 400 | a malformed argument or body | `fields`: names |
| `review_conflict` | 409 | `revision` is not the working text's, or no passage could be applied (section 7.4) | `item`, `passages` |
| `review_source_changed` | 409 | `source_hash` is not the English's | `item`, `passages` |
| `review_passage_changed` | 409 | either of a suggestion's fingerprints (English or live) is not the passage's current one (section 7.6) | `passage` |
| `review_passages_invalid` | 422 | one or more passages refused | `item`, `passages` |
| `review_state_invalid` | 409 | the intent does not fit the item's state | `item` |
| `review_not_waiting` | 409 | `take_back` on an item that is not waiting (section 7.4) | `item` when readable |
| `review_being_applied` | 409 | `take_back` while the waiting publication is being sent (section 7.4) | `item` when readable |
| `review_waiting` | 409 | any write except `take_back` on a waiting item: `save`, `mark_reviewed`, `submit`, `publish`, `check`, `accept`, `return`, `withdraw`, `discard`, a history `restore`, and `mark_reviewed` through bulk confirm, named per item there (sections 7.4, 7.5 and 7.7) | `item` when readable |
| `review_unsupported_source` | 409 | the item's source cannot be translated yet (section 7.2): the item read, and a write on such an item | `note` |
| `review_person_version_present` | 409 | a model's write would change a person's working text or passage (section 3.7) | `item`, `passages` |
| `review_model_publication_not_granted` | 403 | the owner's condition for a model's publication does not hold for this language | `item` |
| `review_rate_limited` | 429 | too many suggestions | |
| `review_suggestion_decided` | 409 | the suggestion was already decided (section 7.6) | `suggestion` |
| `review_feature_unavailable` | 501 | the owner does not offer this feature | |
| `review_unavailable` | 503 | the owner is not ready (schema, contract copy) | |
| `review_grant_invalid` | 400 | a malformed grant | `fields` |
| `review_grant_limit` | 409 | 200 entries already | |
| `review_grant_not_found` | 404 | no such entry | |
| `review_grant_busy` | 503 | the user's grant lock was not obtained | |
| `review_grant_newer` | 409 | the user's grants were written by a newer copy of this contract | |
| `assignment_not_found` | 404 | | |
| `assignment_invalid` | 400 | a malformed request | `fields` |
| `assignment_taken` | 409 | someone else took or was given it first | `assignment`, the piece, when the caller may see it |
| `assignment_item_busy` | 409 | an item is in another live assignment | `items`: `{ "owner", "ref", "assignment_id" }` |
| `assignment_state_invalid` | 409 | the action does not fit its state | `assignment`, the piece, when the caller may see it |
| `assignment_conflict` | 409 | `revision` is not the assignment's | `assignment`, the piece, when the caller may see it |

Owners also pass on WordPress's own refusals, such as `rest_cookie_invalid_nonce`
when a nonce runs out during a long session and `rest_invalid_param`; the
schema's `error` accepts any code beginning `rest_` beside those above. Clients
treat `rest_cookie_invalid_nonce` as "sign in again", keeping what was typed.

## 10. Hooks

Fired after the change is committed; listeners must not throw (owners call them
inside `try` and log).

- `do_action( 'iarf_translation_review_item_changed', array $item, string $result, int $actor_id, array $context )`.
  Owners fire it after every successful intent and restore. `$item` is
  `{ "language", "owner", "kind", "ref", "within", "title" }`; `$result` one of
  `RESULTS` (`saved`, `confirmed`, `handed_in`, `published`, `checked`,
  `accepted`, `returned`, `withdrawn`, `restored`, `discarded`, `queued`); `$context` is
  `{ "note": string, "written_by": int, "as": "person"|"model", "via": "person"|"agent", "at"?: time }`
  (`written_by` 0 for a model's text; `at`, where an owner sends it, is when
  the act happened). The ledger listens to keep
  `last_activity_at` and to move its pieces (section 10.1). For a `queued`
  publication the result is `queued`, with the person who published or
  accepted as actor; when the owner later applies it in full or in part, it
  fires `published` or `accepted` with that same actor, the context of the
  original act and `at` carrying the original act's time (the queued
  publication's `waiting.since`), so the ledger moves the piece then, not at
  `queued`, and its activity clock reads the original act. When it later
  applies nothing, it fires `saved` instead (section 7.4).
- `do_action( 'iarf_translation_assignment_changed', array $after, ?array $before, string $event, int $actor_id, array $context )`.
  The ledger fires it on every change, `$before` null on `created`.
  Assignments are in their public shape without `can` and `progress`. Events
  (`ASSIGNMENT_EVENTS`): `created`, `taken`, `given`, `extended`, `handed_in`,
  `returned`, `done`, `closed`, `given_back`, `lapsed`. `$context` is
  `{ "note": string, "items": [ { "owner", "ref" } ], "via": "person"|"agent" }`
  (the items a `returned` concerns; `via`, how the act was made, section 3.6).
  The ledger itself sends nothing; the community and course plugin notifies
  (TR-14).
- `do_action( 'iarf_translation_assignment_due', array $assignment, string $when )`,
  `$when` is `three_days` or `today`; the daily job fires each once per
  assignment and due date. `$assignment` is the piece in its hook shape, without
  `can` and `progress`, as in `assignment_changed`; the whole payload,
  `{ "assignment", "when" }`, is the schema's `assignment_due` entry
  (section 12).
- Suggestions and their decisions fire no hook. Editors learn of them from
  the queue, its counts and the item's open suggestions (section 7.6).

### 10.1 How the ledger moves a piece

An item of a piece is *reviewed* when its state is `reviewed` and it has no
flag; *handed in* when it is `submitted`; *left* otherwise (an item missing
from the rows read counts as left). `waiting` is a flag for this counting: a
piece is not done while an item of it is waiting, however its state reads.
On `iarf_translation_review_item_changed` for an item in a live assignment the
ledger sets `last_activity_at` only when the change's actor is the piece's
assignee (the activity clock counts only the assignee's own acts; for a
later application of a queued publication it reads the `at` the hook carries,
the original act's time). A `queued` change does that much and no more: it
counts as the assignee's activity and does not move the piece, and neither
does the `saved` an owner fires when a queued application applies nothing
(section 7.4). For every other change it then,
reading every item's row through its owner's `rows` callable as the assignee
(section 11.1):

- `taken`, and no item is left: `handed_in` if any is handed in, otherwise
  `done`;
- `handed_in`, and the change was `returned`: `taken`, event `returned`;
- `handed_in`, and no item is handed in: `done`.

The later `published` or `accepted` for a queued publication moves the piece
under those rules, reading rows with `waiting` cleared. A partial `accepted`
does so too: the reviewer piece may finish while the passages not applied
sit in the accepting editor's working text (section 7.4).

While any item of a live piece is `waiting`, the piece does not lapse, is not
shown as late and gets no due reminders (the daily job of section 11.2 fires
no due hook for it); the lapse check resumes once nothing of it waits, and
its lapse clock runs from that moment, not from the original act, so it
cannot lapse the night it resumes.

On `returned` the due date becomes the later of its current value and today
plus seven days, so a returned piece does not lapse the same night. A change
to an item whose `within` contains a piece's item counts as activity on
that piece (its assignee's work on a session of a piece holding the course),
while the movement rules still read only the piece's own items' rows.

## 11. Assignments (the site platform)

Pieces of work belong to the host installation and live in the site platform,
implemented by TR-15. A product on its own never sees them, only the grants
they give. Routes are under the site platform's review base,
`iarf-site-localisation/v1/review/assignments`.

*Staff* are the owner's staff (the site platform: `edit_others_posts`). An
*editor for a piece* is staff, or a user who has, for every item of the piece,
a valid editor entry with no `assignment` that covers the item; an editor
entry made by taking a piece never counts. *Anyone with a role in the
language* is staff, or a holder of a valid entry in the language with no
`assignment` (any role, any scope). A piece is visible to staff, its
assignee, editors for it and, while `open`, anyone who may `take` every one
of its items; lists show only visible pieces, and reading a piece the caller
cannot see answers `assignment_not_found`, as for one that does not exist,
so no titles leak. `recent` is for editors and staff.

### 11.1 An assignment

| Field | Type | |
| --- | --- | --- |
| `id`, `revision` | int | `revision` rises with every change |
| `language` | string | |
| `title` | string | 1 to 120 characters |
| `note` | string | at most 2,000 characters |
| `items` | list | 1 to 200 `{ "owner", "kind", "ref", "label", "url" }`; the label is the item's title in that language, or its English title, taken from the owner's `rows` when the piece is made; `url` is the item's address in the workbench in the piece's language, `https://<home>/translations/{language}/{owner}/{ref}/`, what a person is sent (it grants nothing) |
| `state` | string | `open`, `taken`, `handed_in`, `done`, `given_back`, `lapsed` |
| `assignee` | person or null | |
| `publishes` | bool | the assignee publishes directly (an editor for these items) |
| `due_on` | date or null | |
| `taken_at`, `last_activity_at`, `closed_at` | time or null | |
| `created_by` | person | |
| `created_at` | time | |
| `external_ref` | string or null | at most 191 characters, for section 5 of the plan (subtitles) |
| `progress` | object or null | `{ "total", "reviewed", "handed_in", "left" }` as section 10.1 counts them, worked out from the items' rows, never stored; null when an owner is absent |
| `can` | object | booleans `take`, `give_back`, `extend`, `give`, `close`, `offer_again` for the caller |

`open`, `taken` and `handed_in` are **live**. An item belongs to at most one
live assignment per language, across containment: an item refuses when it
equals, contains or lies within an item of another live piece in the same
language and owner (the same ref, or either ref in the other's `within`, as
the owner's row gave it when that piece was made); `given_back`, `lapsed`
and `done` free it. A piece that ended is not reopened: "Offer again" makes
a new one. To make a piece the ledger asks each owner's `rows()` as the
creator (an item the creator cannot see is refused); `progress` and the
movement of section 10.1 read the rows as the assignee while the piece is
`taken` or `handed_in`, and as the creator otherwise (open, or ended: an
ended piece's assignee may no longer see its items, and would count them
all left), and an item missing from those rows counts as *left*.

While any item of a piece is `waiting`, the piece does not lapse, is not
shown as late and gets no due reminders (sections 10.1 and 11.2). A piece
given back or closed while an item waits does not stop the application: it
still goes ahead as that person's act, and passages that come back become
the working text of the language's editors (staff where there are none),
with a notice to them and attributed to the person who wrote them (section
7.4). After a piece has ended, only staff may `take_back` one of its items,
and the text then goes to the working text of the language's editors (staff
where there are none), attributed to the person who wrote it, never to a
person who no longer holds the item (section 7.4).

### 11.2 Routes

| Route | Who | Body | Does |
| --- | --- | --- | --- |
| `GET assignments?language=&view=&page=&per_page=` | `mine`: any signed-in user; other views: anyone with a role in the language | | `view` is `open`, `mine` (assignee is the caller, live), `live` or `recent` (ended in the last 30 days, editors and staff) |
| `GET assignments/{id}` | anyone who may see the piece | | |
| `GET assignments/held?language=&owner=&refs=` | any signed-in user | | asks which of these refs a live piece holds (`assignment_held_response`) |
| `POST assignments` | editors covering every item, staff; a reviewer only with `take: true`, one item and `take` on it | `{ "language", "title", "note", "items": [ { "owner", "ref" } ], "take": bool, "due_on": date or null, "publishes"?: bool, "user_id"?: int }` | makes an `open` piece, takes it at once with `take`, or gives it with `user_id` (`take: true` with `user_id` is `assignment_invalid` with `fields: take`) |
| `POST assignments/{id}/take` | `take` on every item, or staff | `{ "due_on": date or null }` | `open` to `taken`; the first request wins, a second gets `assignment_taken` |
| `POST assignments/{id}/give` | editors, staff; `publishes: true` staff only | `{ "revision", "user_id", "due_on", "publishes"? }` | `open` to `taken` for that person |
| `POST assignments/{id}/extend` | editors, staff | `{ "revision", "due_on" }` | a later due date while live |
| `POST assignments/{id}/give-back` | the assignee, editors, staff | `{ "revision", "note" }` | `taken` to `given_back`; what was saved stays with the items |
| `POST assignments/{id}/close` | editors, staff | `{ "revision", "note" }` | a live piece to `done` |
| `POST assignments/{id}/offer-again` | editors, staff | `{ "revision" }` | a `given_back` or `lapsed` piece is copied into a new `open` one with the items that are free; answers `{ "assignment", "skipped": [ { "owner", "ref", "assignment_id" } ] }` |

`GET assignments/held` takes a required, admitted `language`, an `owner`
among the present providers, and `refs`: 1 to 50 unique, valid refs of that
owner, comma separated. Anything else is `assignment_invalid` with `fields`.
The refs' rows are read once as the caller, through the owner's `rows`, and
the language's live items for that owner are read in one query; a ref absent
from the rows, or held by no live piece, is left out of the answer, which
keeps the order of `refs`. A ref is held when a live item of the same language
and owner has the same ref (`same`), or has the ref in its row's `within` (the
ref lies inside a held thing, `within`), or names the ref in its own stored
`within` (a thing inside this ref is held, `contains`); one entry per ref,
the first of `same`, `within`, `contains`. Each entry (`assignment_held`)
carries the relation, the piece's `id` as `assignment_id`, its `state`
(`open`, `taken` or `handed_in`), its `assignee` and `due_on`, and `mine`,
true when the caller is the assignee. `assignee` and `due_on` go to everyone
who may view the item; for `contains` the assignee and due date are null, as
the piece holds something inside this ref, not the ref itself. `title` is
the piece's title only when the caller may see the piece, as above,
otherwise null, so no title leaks.

Every other write answers `{ "contract": 1, "assignment": ... }`; lists answer
`{ "contract": 1, "language", "view", "page", "per_page", "total",
"assignments": [...] }`, newest first. `publishes` defaults to `true` only
when staff give the piece to a named person, through `user_id` on make or
through `give`; an open piece (made without `user_id`, or with `take`)
defaults to `false`, staff may still send `publishes: true` for it
explicitly, and a later take keeps the piece's value. `true` from anyone but
staff is `review_forbidden` (an editor may not make an editor). A piece holding any item of
another owner may be made, given or offered again only by an administrator, or through a
standing entry of that owner covering its other-owner items (an editor entry when the piece
publishes, an entry that may take them when it does not): a caller who counts as staff only
through `edit_others_posts`, without `manage_options` and without such an entry, is refused
`review_forbidden` (which a give may also change, by changing `publishes`). Taking
gives the assignee an entry
with role `editor` when `publishes` is true and `reviewer` otherwise, scope
`{ "owner", "refs" }` per owner of the items (one entry per owner),
`assignment` set and `expires_at` null, with the note `Piece of work <id>`;
the piece's end removes them. A due date chosen when taking defaults to
fourteen days from today and may be from today to ninety days ahead; an
extension may reach 180 days ahead. A write whose `revision` is not the
piece's current one is `assignment_conflict`.

Taking and giving, in this order and with no transaction around the helper
(whose reads must not see a stale snapshot): take a named lock for the piece;
read it and refuse unless `open` (`assignment_taken` when someone else holds
it, `assignment_state_invalid` otherwise); check the caller's right; update
`open` to `taken` with the state in the condition; then write the grant
entries through the helper. The piece is taken before its entries are
written, so the ledger already counts it live for the assignee when a later
owner's entry is written (while it is still open, an earlier owner's entry
would be tidied away as dead). If the update changes no row, answer
`assignment_taken`; if a grant write fails, set the piece back to `open`
only if it is still taken by that person, withdraw the entries written, and
answer the error. Making a piece or offering it again checks containment
and inserts under a named lock per language (five seconds; a lock not
obtained is `review_grant_busy`), the unique key on the live items being the
database's backstop for identical refs. Every write from staff may come from
a browser or a credential; a write from anyone else that is not a person's
request is `review_requires_person`, and the act records `via`. Every end
frees the live items, sets `closed_at` and withdraws that assignee's entries
(a failure there is logged, not fatal: the ledger's answer already ends the
grant). When a user account is deleted, every live piece of theirs becomes
`given_back` with the note "The account was removed" (actor 0, `via:
agent`); withdrawing a role does not end pieces, staff close them.

Daily job: a `taken` piece whose due date and last activity (when set) both
lie more than seven days back becomes `lapsed`;
`iarf_translation_assignment_due` fires three days before the due date and
on the day, once each, following an extension; entries of ended pieces are
removed and every holder's entries pruned. A second run the same day changes
nothing and fires nothing. While any item of a piece is `waiting` (read
through its owners' rows), the daily job neither lapses it nor fires its due
hook; the lapse check resumes once nothing of it waits, with its lapse clock
running from that moment, not from the original act, so it cannot lapse the
night it resumes.

### 11.3 Grants and people (the site platform)

- `GET grants?language=&page=&per_page=` (staff; an editor sees their language):
  every valid entry of every holder in the language the caller may see, whatever
  owner its scope names (`{}` and another owner's entries included):
  `{ "contract": 1, "page", "per_page", "total", "people": [ { "user": person, "grants": [ entry, ... ] } ] }`.
- `POST grants` with `{ "user_id", "language", "role", "scope", "expires_at", "note" }`:
  whoever `can_give()` allows; staff from a browser or through an agent, others
  only as themselves (section 3.6). `{ "contract": 1, "user": person, "grant": entry }`.
  A grant whose scope is `{}` or names another owner needs `manage_options` from
  a caller who counts as staff only through `edit_others_posts`; such a caller
  may give it only as an editor may (section 3.5), from their own browser, and
  is otherwise refused `review_forbidden` from their browser and
  `review_requires_person` through an agent (section 3.6).
- `POST grants/{user_id}/{grant_id}/withdraw`: staff, or the editor who could
  have given it, with the same `manage_options` rule for `{}` and another
  owner's scopes, refused the same two ways. `{ "contract": 1, "user": person, "withdrawn": true }`.
- `GET people?search=` (staff and editors, two to 60 characters):
  `{ "contract": 1, "people": [ person, ... ] }`, at most 20.

WP-CLI: `wp iarf-site-localisation review grant|withdraw|grants|holders`, with
`--user` naming the administrator who acts.

### 11.4 Glossary

`GET glossary?language=` (anyone with a role in the language):
`{ "contract": 1, "language", "terms": [ { "source", "target", "note" } ] }`,
the site's glossary for that language, read-only.

### 11.5 The MCP tool

The site platform offers the piece routes as a third MCP tool,
`iarf_site_translation_work`, listed to staff only and only while ready, like
the review and roles tools. Its actions are `list`, `get`, `make`, `take`,
`give`, `extend`, `give_back`, `close` and `offer_again`, mapped to the
routes above, and every answer is the route's answer, so items carry `url`.
`people` stays on `iarf_site_translation_roles`. Its guide,
`iarf://site-translation-work/guidance`, says how to give one page to one
person, that the answer's item `url` is the link to send, that the tool
sends no mail (the email is drafted in the instructing person's own mailbox,
for them to send), and the two ways of working: one page to one person, and
pieces of about twenty items cut from a filter.

## 12. Validation, fixtures and conformance

`schemas/review-v1.schema.json` holds every shape as a `$defs` entry, named as
in the table below. It uses only this subset of JSON Schema 2020-12, which both
validators implement and nothing else may use: `type` (a string or a list of
strings), `enum`, `const`, `properties`, `required`, `additionalProperties`
(`false` or a schema), `items`, `minItems`, `maxItems`, `uniqueItems`,
`minLength`, `maxLength` (in Unicode code points), `pattern` (anchored,
written to mean the same in PCRE and in JavaScript with the `u` flag, and in
PCRE with the `D` modifier, as the conformance validator uses it, or `"/a\n"`
passes), `minimum`, `maximum`, `$ref` (only `#/$defs/<name>`) and `oneOf`.

| `$defs` name | Shape |
| --- | --- |
| `person`, `time`, `date`, `language`, `ref`, `owner`, `kind` | the identifiers |
| `grant_entry`, `scope`, `grants_list`, `grant_request`, `grant_response`, `withdraw_response`, `people_response` | grants and people |
| `provider` | a registration entry, without `rows` |
| `summary`, `item_row`, `items_response`, `passage`, `item`, `machine_check`, `intent_request`, `intent_response`, `confirm_request`, `confirm_response` | the review routes; `intent_request` is a `oneOf` of one shape per intent, each with `intent` as a `const`, so `as` is required for `publish` and `check` and `doubts` appear only where section 7.4 allows them; `passage` is a `oneOf` of its timed, untimed (both times null) and legacy (no timing fields) shapes, so a passage with only one time matches none |
| `mcp_arguments` | the MCP tool's arguments (section 7.8): one flat object, no top-level `oneOf`; `passages` is the enum for `item` and the list for `save` and `publish` |
| `history_list`, `history_version`, `version_response`, `restore_request` | history |
| `suggestion`, `suggestion_request`, `suggestion_response`, `suggestion_passage`, `suggestion_passages`, `suggestions_list`, `suggestion_decision` | suggestions |
| `error`, `refused_passage` | refusals |
| `assignment`, `assignment_item`, `assignment_list`, `assignment_create`, `assignment_take`, `assignment_give`, `assignment_extend`, `assignment_note`, `assignment_revision`, `assignment_response`, `assignment_held`, `assignment_held_response`, `offer_again_response` | assignments |
| `glossary_response` | the glossary |
| `item_changed`, `assignment_changed`, `assignment_due`, `assignment_hook` | the payloads of the three hooks and the piece shape they share (without `can` and `progress`), for listeners' tests |

`examples/<name>.json` is one valid value of each top-level shape, consistent
with the rules as well as the schema. Both
validators expose `validate( name, value )`, returning a list of errors
(`path`, `message`), empty when valid. `fixtures/conformance-cases.json` lists
values each validator must accept or refuse, including the cases where
hand-written validators drift apart (a trailing line feed before `$`, non-ASCII
digits, integer-like keys, `{}` against a list); the contract's own tests also
run every case and example through Ajv (a development dependency, never
vendored), so both validators agree with the schema itself.
`fixtures/grants-cases.json` lists
cases for `can()` with the entries, the ledger's live assignments (or no
ledger), the time, the action, the item and the answer.

Some rules above are the owner's to keep because this subset cannot enforce
them: `start_ms` not exceeding `end_ms` (section 7.3); an intent response's
`passages` only with `published` or `accepted`, and then only passages with
reason `live_changed` (section 7.4); and an item's `waiting` object only
while its `waiting` flag is set, and the flag not set without the object
(section 7.3).

**Conformance, for every owner.** An owner's tests build real responses through
its own routes (with its own fixtures) for `summary`, `items_response`, `item`,
`intent_response`, `confirm_response`, each error code it can return, and,
where it offers them, the history and suggestion shapes, and validate each
against the schema. They include the agent route through a request that is not
a person's: `save`, `publish` with `as: model` and a `check`, a separate
`check`, both `review_person_version_present` refusals and their
`replace_person_version` overrides, a model's publication of changed passages
only over a `reviewed` live text (allowed, the person's other passages kept), a
model's publication over a person's working text (which stays), and each MCP
action through the tool. An owner offering suggestions must also test,
through its real routes: the idempotent resend (200 with the existing
suggestion, creating nothing and counting nothing against the limits); the
rate limits (a sixth open suggestion by one person on one passage, and the
21st creation in a rolling hour, are 429 `review_rate_limited`); list scope
(a reader with no role sees only their own suggestions, sees their state
with the decision fields null, and gets `review_not_found` once the item is
no longer public); the 404 rule of section 7.6 (nothing reveals whether an
unseen item exists, and 403 only on the English, a `link` kind, no live
text, or no public page of its own); the order of
checks on creation, a live-text change under the reader answering 409
`review_passage_changed` as an English change does; and the conditional
decision (two deciders cannot both
succeed: one gets 200, the other 409 `review_suggestion_decided`, and a
decision on an item no longer served to the caller there is 404 for both
states). An owner whose items can wait must also test, through its real
routes: a `queued` publish and accept with the waiting flag, the waiting
read of section 5 (queued text in `working`, live text in `live`, no draft,
state as before), its `can` and the item hook; the baseline rule (a passage
applies only where the live text still has the fingerprint stored when the
person first changed it, and an unchanged passage never carries
`live_changed`); every write except `take_back` on a waiting item refused
`review_waiting` (including `confirm`, `check`, `withdraw`, `discard` and a
history `restore`, and a waiting item skipped with `review_waiting` in bulk
confirm), in the order of section 7.4 (authorisation, a resent identical
`publish` answered `queued` again, `review_being_applied` for `take_back`,
then `review_waiting` before conflict and source changes); the sending and
`take_back` compare-and-swap (exactly one wins, a failed attempt clears
`sending`, sending does not move `revision`); the later application in full
(`published` or `accepted` clearing `waiting` and moving the piece, with the
original act's time in the hook), in part (partial `accepted` leaving
`submitted` with the passages in the accepting editor's working text), and
applying nothing (hook `saved`, activity only); `take_back` after a publish,
after an accept (text to the editor, `submitted` again) and of a model
publication (staff only, discarded), after its piece has ended (staff only,
the text going to the language's editors, attributed to its writer),
with `review_not_waiting` and `review_being_applied` in the refusal order of
section 7.4; a piece that does not lapse, is not late and gets no due
reminders while an item waits, its lapse clock restarting when nothing waits
so it cannot lapse that night, and passages coming back after it ended going
to the language's editors; `media` served only where `can.view` is true,
agents included, its `src` served only to such callers or unguessable and
short-lived, with clients refusing a resolved `src` on another origin. Its
tests also run `fixtures/grants-cases.json` against the helper copy it
vendors. **Clients** (the workbench and the products' screens) test their
requests against the request shapes and run against the examples as server
answers. A paired change states the shapes it changes in both packets and is
tested in the other side's real call shape.

## 13. Shared interface parts

`ui/` holds the four parts the three screens are built from: `review.css`,
`passage-editor.js`, the wording (`review.pot` and its translations in
`ui/languages/`) and `anatomy.md`. They are specified in `ui/anatomy.md`.

Their `iarf-review*` class names, `--iarf-review-*` custom properties and the
`<iarf-passage-editor>` custom element are compatibility names, kept by the
owner's decision of 17 December 2026: a host styles these names as they are,
and a neutral installation uses them too.

## 14. Vendoring

`manifest.json` lists every vendored file with its SHA-256 and the contract's
`revision`, read from the helper's `REVISION`; `node vendor.mjs manifest` writes
it (canonical source only) and `node vendor.mjs check` verifies it, failing on a
missing, changed, extra or stale file. A product keeps `review.config.json`:

```json
{ "version": 1, "vendorDir": "inc/review-v1", "groups": [ "php", "ui", "conformance" ] }
```

with groups `php` (the helper), `ui` (the four parts, without the reference
screenshots) and `conformance` (schemas, examples, fixtures, both validators).
`scripts/review-vendor.mjs check --config review.config.json` verifies the local
copies against the vendored manifest; `--source <absolute path>` also checks
them against the canonical directory; `sync --source <absolute path>` copies
them. Builds never reach outside the product. Each product's tests pin the
manifest's `sourceRevision`.

## 15. Changing this contract

A change that keeps every shape valid (a new optional field, a new method) is a
new revision of v1: raise `REVISION`, describe it here and regenerate the
manifest. Owners that need it check `iarf_translation_review_ready_v1( N, ... )`.
Anything else is a v2 in a new directory. Copies change in each product's own
release, and on a site that runs all three, the site platform's copy (loaded
first) must be at least as new as any other product needs, so it ships first.

Revision 3 (12 December 2026) adds the `held` route of section 11.2, with
`assignment_held` and `assignment_held_response`, and makes
`assignment_extend.due_on` a date. The route always refused null, so nothing
that the route accepted changes meaning; the site platform's readiness checks
still ask for revision 1, and nothing else needs revision 3 yet.

Revision 4 (12 December 2026) settles suggestions (section 7.6). It adds the
passages read (`suggestion_passages`), the helper's `suggest` action,
`by_via` and `decided_note` on a suggestion, the decision's rules and
response, the text limits and refusals (`review_passage_changed`,
`review_suggestion_decided`, and the passage reason `same_as_live`), the
listing scope and defaults, how the rate limit counts, and the MCP actions
`suggestions` and `decide_suggestion`. No owner offered suggestions before
this revision, and no route, field or code that revision 3 defined changes
meaning. A revision-3 consumer keeps working only by re-vendoring the
schema together with the helper: each vendoring product must update the
pin (its pinned helper SHA-256), the `REVISION` assertion (revision 4,
checked with `ready( 4 )` where it offers suggestions), and the manifest
(regenerated from the canonical source). An owner offers `suggestions`
only once its copy is revision 4, and the site platform's copy ships first, as
above.

Revision 5 (13 December 2026) adds subtitle items and publications that wait,
for the course subtitles design. It defines the `subtitle` kind
(ref `subtitle.<source track id>`, within its session and course, `opens:
editor`), passage `start_ms` and `end_ms` (both or neither, null where an
owner has no times) and `live_changed`, item `media` on the item read alone,
the `waiting` flag on rows and items with its summary count and queue filter,
the item's `waiting` object and `can.take_back`, the `take_back` intent
(result `saved`, refusals `review_not_waiting` and `review_being_applied`),
the `waiting` feature word, 409 `review_waiting` for writes on a waiting
item, the `queued` result with its hook and ledger rules (sections 10 and 10.1),
and partial application: a `published` or `accepted` answer may carry
`passages` with reason `live_changed` for those not applied (sections 7.4
and 8). Every new field is optional in the schema, with the defaults in
section 5, so a revision 4 answer stays valid; an owner offering these
shapes checks `ready( 5 )` and re-vendors the helper and schema together,
updating its pin and the manifest as revision 4 required. No owner serves a
subtitle item under this revision alone: the community and course plugin builds
that (TR-63a).

Decisions taken after a review of this revision settle its waiting readings:
the baseline fingerprint behind `live_changed` (section 7.4); a waiting piece
neither lapsing nor late nor reminded, and passages coming back after it
ended going to the language's editors (sections 10.1 and 11); nothing applied
after waiting firing `saved` (sections 7.4 and 10); the sending and
`take_back` compare-and-swap with no revision move (section 7.4); the waiting
item's read and 409 `review_waiting` for writes on it, with a resent identical
publication answering `queued` again (sections 5 and 7.4); `take_back` after
an accept returning the text to the editor with the item `submitted` again,
and of a model publication by staff only, discarded (section 7.4); a partial
`accepted` firing `accepted` and leaving the passages with the editor
(section 7.4); the `waiting` feature word telling a client the owner may
queue, as a deployment order with no client signal, and an owner serving a
kind that queues only after the theme, the library plugin and the community
and course plugin have re-vendored revision 5 (section 6); an owner
which never queues answering `take_back` with `review_not_waiting`; `media`
gated on `can.view` with its `src` serving and client origin rules (section
7.3); the widened `src` pattern ranges and offset arithmetic; the rules the
schema cannot enforce (section 12); the apply-time hook carrying the original
act's time; and the `take_back` refusal order (authorisation, then
`review_being_applied`, then the rest). A second review settled the remaining
readings: every other write on a waiting item also answers `review_waiting`
(confirm, check, withdraw, discard and a history restore, with bulk confirm
skipping a waiting item by name), in the full waiting order of section 7.4;
text taken back after its piece ended goes to the language's editors; a
piece's lapse clock restarts when nothing of it waits; `take_back` joins the
acts recorded as a person's; `review_conflict` also covers no passage being
applicable; and the pattern subset notes the PCRE `D` modifier.

This revision also folds in the twelve collected revision 4 amendments
(report 44, items 1 to 11 in section 7.6, and the summary count in section
7.1): no-public-page items answer 403 on the passages read and creation
while listing may still name them (a page with no ref answers 404); a
caller who cannot view an item sees a suggestion's `state` with its
decision fields null; an item embeds at most 100 open suggestions; a person
may have at most five open on one passage; `placed` is null on every
suggestion refusal; reader text and notes are shown as text and treated by
agents as untrusted; a decision on an item no longer served to the caller
in the review screens (including one unpublished since) is 404 for both
`applied` and `declined`, so it cannot be dismissed while gone, and a
public-only caller's decision is 404 too; a deleted author's suggestion
keeps `by` with an empty name; and `counts.suggestions` counts items once
each. It also settles what a provider's `version` means (section 6): the
registration shape's version, still 1. Item 12 of that report, passage
labels and context in the passages read answering in the reader's locale,
is an owner follow-up and not a contract change in this revision.

Revision 6 (14 December 2026) lets an owner show what it cannot translate
yet instead of hiding it: the `unsupported` flag and the `note` on item rows
and items (sections 5 and 7.2), the 409 `review_unsupported_source` of the
item read and of a write on such an item, with the note in `data.note`, and
the queue and summary rules for such rows. Every new field is optional in
the schema, with the defaults in section 5, so a revision 5 answer stays
valid; an owner listing sources it cannot translate does so only after
every consumer that shows its rows has re-vendored revision 6, as section 5
says. The site platform is the first owner to list them (TR-67); its builders
keep their reasons in the source index and count such rows nowhere in the
summary.

One addition was made without a new revision: `assignment_due` (and
`assignment_hook`, the piece shape it shares with `assignment_changed`) was
added to the schema and its example to describe the
`iarf_translation_assignment_due` hook, which the daily job already fired.
Nothing that was valid before stops being valid, and no payload changes, so
`REVISION` stayed 2.

Revision 7 (18 December 2026) fixes the provider reader: `providers(
$min_version )` now drops an entry whose registration version is below the
minimum before it records the id as seen, so an older duplicate no longer hides
a newer one (section 6). No shape changes; every earlier method and pinned hash
stays, and the shared interface parts changed with it (sections 13 and 15).
Revision 7 file SHA-256: `5e7bf8315ccf6e6b6e0b5144b17a190585f7c492038b5e4f137647dba55ddf3c`.

On 19 December 2026 the prose and the six language catalogues were reworded so
that they name no particular installation. No shape, message or helper changed,
so the revision stays 7.

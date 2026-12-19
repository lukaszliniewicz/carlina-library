# Disposable historical migration fixture

`historical-upgrade-rehearsal.php` is a small, synthetic and anonymized
fixture for the opt-in local rehearsal:

```sh
npm run test:migration-rehearsal
npm run test:migration-rehearsal:php85
npm run test:migration-rehearsal:mariadb
npm run test:migration-rehearsal:wp69
npm run test:browser-smoke
npm run test:editor-save:browser
FL_MIGRATION_REHEARSAL_SCOPE=youtube-upgrade npm run test:migration-rehearsal
```

It is not a production backup, a representative production database, or an
assertion about any particular deployment. It starts from a freshly installed
disposable WordPress database, builds the current Free Library release archive
through the shared packaging contract, installs and activates that archive,
then creates only these 1.6-compatible conditions:

- stored version `1.6.9` and pending migration flag `yes`;
- one anonymous legacy item with a matching YouTube version and a private
  bare-only legacy item using synthetic IDs;
- duplicated local shared-access grants (the newer unique index is removed);
- the exact old encryption-MIME default that unreachable `upgrade_to_1_0_1()`
  would rewrite, used as a meaningful historical-method sentinel;
- selected additive 1.7 tables and media columns removed; and
- one synthetic annotation with a derivable PDF locator after the legacy
  `tags`, `sort_key`, and `item_location` schema has been removed.

The exercise checks that `upgrade_check()` preserves the gated state. Actual
localization preflight/apply restores schema and other normalization while leaving
bare YouTube untouched; verify must refuse unresolved debt. The normally registered
selected planner creates a private reviewed manifest for the bare and matching
standalone records. Actual CLI apply requires the explicit administrator, digest
and confirmation; missing principal/confirmation preserves the complete preimage.
The fixture proves exact attachment defaults, unchanged retained identity/ownership,
monotonic changed-item revisions, immutable receipt replay, exact inverse/replay,
and fresh reviewed reapply before clean verify. Manifests persist outside public
WordPress in an owned disposable volume and are removed with that project.

Reading-workspace migration then proves its index/locator backfill. A checksummed
database-only dump taken before apply is restored and the original gated state
and zero-version bare item return exactly. This standalone synthetic proof does
not authorize or prove owner-specific LMS conversion. The `youtube-upgrade` scope
retains package/normal-bootstrap, localization, selected conversion/inverse,
reading-workspace, current source-schema admission and database restore, while
skipping unrelated source composition and historical source-schema fault matrices.
It is focused upgrade evidence, not complete migration/release acceptance.

The base Compose definition and its PHP 8.5/MariaDB overrides lock official
multi-platform WordPress `7.1.3` image indexes refreshed on 2026-10-08. Unchanged
WP-CLI `2.12.0` pins are paired under PHP `8.2` by default or PHP `8.5` through the
second command, plus MySQL `8.0.45` by default or MariaDB `10.11.18` through the
third. The fourth command builds a disposable WordPress 6.9.6 application image
from the digest-pinned official 6.9/PHP 8.2 base and the official WordPress.org
archive. The downloaded archive's SHA-1 matches WordPress.org's published
`81b3c1939dfbf0e18acb64b1284e217786b3f5d3`; BuildKit enforces SHA-256
`9324ca095ff3e51b4a9ab11c01d6fc94fb6eb65a010a3387092153370142187f`.
Image references and archive checksums are checked in rather than
caller-supplied. The runner rejects other WordPress/runtime/database labels and
verifies the actual core, CLI/application PHP, and database versions. It
publishes no port. The current plugin source is not mounted into the containers.
Instead, a fresh temporary ZIP is checksum-verified across the host/container
boundary, installed through WP-CLI into the disposable WordPress volume,
bootstrapped inside the WordPress application image, checked for forbidden
development trees, and passed through the locked Composer runtime verifier
before fixture setup. The disposable CLI runs as its container root only
because checkout fixtures and temporary bind mounts may be owner-readable; its
HOME and WP-CLI cache are explicitly kept under `/tmp`, and `--allow-root` is
limited to that disposable container. Runtime-generated secrets, project name,
package, Compose volumes, output files, database dump, and locally built image
are removed on success, failure, or a termination signal.
The default Compose project is a fresh `flmig-` plus 12 random hexadecimal
characters; an optional override is rejected unless it has that exact narrow
shape, so it cannot target a broad or ordinary Compose project.

Ordinary WP-CLI calls default to a fresh container. Set
`FL_MIGRATION_REHEARSAL_CLI_MODE=reuse` to retain one verified project-owned
CLI container and start a fresh PHP process for each call. Fixed fault-fixture
invocations retain their existing launches. The bounded native qualification
covers process/principal isolation, persistent options, failure propagation and
cleanup; full-row timing and acceptance in this mode remain pending the next
required packaged run. Unknown mode values fail before resources are created.

The fifth command reuses the default packaged row, downloads the browser build
pinned by Playwright 1.62.0, and adds a browser-only Compose override. Only the
WordPress HTTP service is published, on a Docker-assigned `127.0.0.1` port; the
database remains private. After all migration postconditions pass, a separate
synthetic fixture removes provider references, assigns the public Book type,
and verifies anonymous discovery before Chromium opens the fresh Catalogue
permalink. The browser checks the mounted application, catalogue heading,
synthetic item, and same-origin REST response while blocking and failing on
external requests. Private synthetic records additionally exercise authenticated
editor replacement, clear, invalid manual drafts, and nested unit/auxiliary saves
through real REST writes and readback. Four finite MU-fixture faults additionally
prove required-read and response-read failures, applied update/create writes with
lost acknowledgments, guarded retry, exact reopening and unknown-create discovery.
Independent CLI reads verify ownership, revisions, retained media and attempt counts.
The guard requires the owned database, loopback site and synthetic administrator;
it is outside the plugin ZIP. Disposable credentials travel only in the child
environment; tracing stops before login. Bounded login field checks handle core's
delayed focus. Login failures omit credential details and capture no artifacts.
Other failures retain a private screenshot, with a trace only for the anonymous
portion. Successful runs remove both.

The sixth command selects `editor-save` in the same runner. It retains the exact
package installation, historical localization/reading migration, current source
schema admission, browser journey, guarded database restore and resource cleanup.
It skips unrelated source composition and historical source-schema fault matrices;
the default `full` scope and fifth command retain those checks for wider acceptance.
This focused row is editor evidence, not full migration or release acceptance.

Base-row coverage is intentionally limited to database migration lifecycle behavior. It
does not contact Google, YouTube, S3, WebDAV, Nextcloud, a filesystem provider,
or any live deployment; it also does not cover media-byte migration or provider
cleanup. Docker may fetch pinned public images, and the 6.9.6 build may fetch
the checksum-locked public WordPress.org archive. The run creates a disposable
`wordpress_files` Docker volume for the fresh WordPress installation;
successful teardown removes it, and teardown failure makes the rehearsal fail
visibly. It does not mount the host plugin source or create provider/live-
installation filesystem state. The database dump cannot restore WordPress
files or external state, so that volume is lifecycle scaffolding rather than
part of the database rollback claim. The fresh working-tree package is
package-shaped evidence, not a retained, signed, or remotely exercised release
artifact.

## Offline production-derived fixture sanitizer

`production-derived-fixture-sanitizer.php` and its runner provide the P0-08
strategy for turning a caller-supplied **local** single-site WordPress SQL dump
into a lower-risk migration fixture. The runner has no SSH, remote database,
provider, deployment, or source-data download path. It imports only the named
local file into a randomly named, portless Compose database and uses a
database-scoped non-root account for import and export.

Run the completely synthetic rehearsal first:

```sh
npm run test:fixture-sanitizer
```

That lane creates fake private users, posts, comments, catalogue metadata,
provider IDs, local paths, reading annotations, credentials, cleanup state, and
an unrelated plugin table. It proves those sentinels do not survive the
sanitized dump. It is opt-in and is not part of `npm test` because it requires
Docker and creates disposable volumes.

Real-input mode is intentionally awkward enough to discourage an accidental
production-dump drive-by:

```sh
FL_FIXTURE_I_UNDERSTAND_SOURCE_IS_SENSITIVE=YES \
  bash tests/integration/run-production-fixture-sanitizer.sh \
  --input /absolute/path/to/local-source.sql \
  --output /absolute/path/to/new-sanitized-fixture.sql
```

The input must be a readable regular non-symlink file. The output and its
`.sha256` sidecar must not already exist. The runner verifies the input SHA-256
before and after import, rejects database selection/destruction, server-side
file access, accounts/grants, definers, triggers, events, routines, and views,
and never overwrites or commits its output. A non-default WordPress prefix can
be supplied as `FL_FIXTURE_TABLE_PREFIX`; it is accepted only as a short SQL
identifier. Both Compose project and database names are rejected unless they
match their narrow disposable prefixes. SSH/TCP Docker contexts are rejected so
the sensitive local input cannot be sent to a remote container engine.

Inside the imported database, the sanitizer independently checks the exact
random database name and a one-run database sentinel before writing. It runs
through WP-CLI with imported plugins and themes skipped, rejects Multisite,
drops database programs, views, and unrelated plugin tables, then:

- clears WordPress posts, comments, terms, links, and their metadata;
- replaces user login/profile fields and passwords, removes personal user
  metadata, and reduces roles to deterministic fixture administrator/subscriber
  definitions;
- derives secret, queue, topology, and behavioral option handling from the
  current Free Library configuration contract and clears plugin activation;
- preserves numeric Library IDs and relationships while replacing dates,
  provider IDs, paths, URLs, hashes, tokens, prose, filenames, and structured
  keys/values with one-run HMAC pseudonyms; and
- writes a machine-readable manifest and performs a separate verification pass
  before export. Serialized values are decoded with PHP classes disabled.

The output is **not automatically safe to publish**. It deliberately preserves
schema, categorical workflow states, numeric IDs/relationships, row counts,
and overall data shape. Those facts may themselves disclose installation size
or behavior. Generic sanitization can also miss a future column whose semantics
the current contract does not understand. Review the SQL manually, run secret
and provenance scans, and obtain the relevant data-owner approval before adding
any derived fixture to Git. Never point this runner at a live database or use it
as a backup substitute. Create the source dump through a separately authorized,
read-only operational procedure, store it securely, and delete it according to
the applicable retention policy.

The output contains database state only. It contains no media bytes and cannot
exercise filesystem/provider rollback, host tables, BuddyPress data, or
another plugin's migration because unrelated tables are intentionally removed.
The current synthetic rehearsal proves the sanitizer mechanics; it is not yet
evidence that any real production-derived fixture has been reviewed or approved.
Docker may pull the three digest-pinned official images when they are not
already cached; that is the lane's only intended network access.

## Focused contributor classification

The source-only editorial runner can select the existing six native contributor
classification/author-REST races independently of the wider import matrices:

```sh
FL_EDITORIAL_COMMAND_REHEARSAL_SCOPE=network-contributor-classification \
FL_EDITORIAL_COMMAND_REHEARSAL_DATABASE=mysql8.0 \
bash tests/integration/run-editorial-command-rehearsal.sh
```

It reuses the shared setup and final restoration, the complete 32-table current
census and actual host declarations. `FL_EDITORIAL_NETWORK_FIXTURE_PLUGIN_DIR`
may point to a frozen host plugin source. It grants no provider access or
installed/package acceptance; the wider `network-import-atomic` selector retains
its additional matrices.

The separate `canonical-author-photo` selector checks three database-only cases:
borrowed path persistence/rollback, stale canonical preimage refusal and actual
metadata creation/path writes after removing the three author marker columns.
It intentionally contracts only its disposable author schema and then destroys
the project; it does not restore that schema or prove copied bytes, provider
state, web-service UID, installed conversion or deployment. The focused fake
continues to prove complete selected-attachment flow and prepared SQL shape.

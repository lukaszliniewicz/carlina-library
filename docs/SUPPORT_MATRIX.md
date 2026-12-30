# Support matrix and acceptance evidence

**In short:** the plugin declares WordPress 6.9 or later and PHP 8.2 or later, with MySQL 8.0 or later or MariaDB 10.6 or later. Recorded testing covers WordPress 7.1.3 as the primary packaged target (7.1.4 with PHP 8.5.12 in the latest installed checks, and 6.9.6 as a labelled historical row), PHP 8.2 and 8.5, MySQL 8.0.45 and MariaDB 10.11.18, and Chromium desktop and phone journeys. Physical Android/PWA devices and other browser versions remain unverified, and no formal support declaration has been made yet.

**Reconciled:** 2026-11-02 from source/package receipts and the dev/production
acceptance below. Physical-device and provider-health limits remain explicit. The
[plan](../IMPLEMENTATION_PLAN.md#where-things-stand)
owns remaining acceptance; this matrix owns environment and proof limits.

## Declared baseline

- PHP 8.2 is the minimum in plugin/Composer metadata and both PHPStan lanes.
- The database minimum is MySQL 8.0 or later, or MariaDB 10.6 or later; the
  collections list uses `ROW_NUMBER()`.
- WordPress 7.1.3 is the primary packaged target. WordPress 6.9.6 is a labelled
  historical compatibility row, not the primary development target.
  The latest installed dev/production checks use WordPress 7.1.4/PHP 8.5.12.
- Node 24.18.0/npm 11.16.0 has recorded execution; other admitted engine versions
  remain unverified. [Static analysis](STATIC_ANALYSIS.md) owns compatible pins.
- Docker fixture use does not constitute a supported standalone distribution.
  P4 packages the same WordPress/plugin artifact with its neutral shell theme.
- Executed rows do not establish a broader database/browser range or public
  release readiness. The first public support declaration remains an owner decision.

## Recorded release and local evidence

| Evidence | Accepted scope | Boundary |
| --- | --- | --- |
| Maintenance promotion: 2026-11-02 | Library 1.7.135 passes exact dev/production parity for all 1,489 files, stored-version convergence, real SDK models, gateway readiness and unchanged schema/theme/retained media states on WordPress 7.1.4/PHP 8.5.12. Dev passes authenticated owner workspace and EPUB text rendering; production Chromium desktop/phone catalogue/detail/reload, current asset versions/bytes, anonymous privacy refusal and unchanged MCP identity pass. A fresh off-host database backup passes an isolated 374-table restore; preceding serving code is retained. | Library-only promotion alongside existing host 1.1.734. The owner dev journey required a longer wait and does not establish a latency guarantee. No physical-device, every-provider or public-release claim. |
| Historical WordPress compatibility | Earlier artifacts passed the labelled WordPress 6.9.6 row. | Historical evidence; the final 1.7.135 archive does not inherit an exact-package WordPress 6.9 claim. |
| Deployed M-03 package/editor | The exact 1.7.133 ZIP passes the primary full PHP fault cases plus a fresh corrected Chromium editor/recovery/image/retirement/database-restore row. Only the obsolete browser child-ID lookup changed between those runs. Selected historical upgrade/restore scope also passes PHP 8.2/MySQL, PHP 8.5/MySQL and PHP 8.2/MariaDB. | Case composition with exact matching runtime/fixture inputs; the initial full invocation failed its test assertion. Extra engine rows do not claim full-scope repetition. |
| Local M-08b final source | The 1.7.135 candidate passes the literal default test command, quality, both full PHPStan lanes, security ratchet, shell/workflow, runtime inventory, public-documentation and build/package gates. | Frozen inputs and clean checkout; build is reused from the complete final ZIP command. Deliberate native/query/stream findings retain their reviewed dispositions. |
| Local M-06a item projections | WordPress 7.1.3/PHP 8.2.34 on MySQL 8.0.45 and MariaDB 10.11.18 pass required policy failures, positive identity controls, complete/refused depth/width/output guards, root-media and explicit omission. A 1,001-child outline walk proves bounded SQL, current authority/revocation, typed Core REST admission and unchanged state. Coherent source/build gates pass. | Frozen source overlay with real locked dependencies and fixture UID 0; CLI Core/SQL proof. Current compiled package/browser, service-UID, installed and cold-request performance qualification remain separate. |
| Local M-06b private pages and independent requests | The exact 1.7.134 ZIP passes WordPress 7.1.3/PHP 8.2.34 on fresh MySQL 8.0.45 and MariaDB 10.11.18 with normal durability. A 100-row private page uses 415/412 first/repeat queries; seventeen independent processes per engine prove public/private pagination, wrong-principal refusal, current revocation, exact inverse and zero measured writes. All predefined query/time/payload/heap caps pass. | CLI PHP with the default object cache and CLI opcache disabled, synthetic protected-PDF metadata and explicit Core setup before measurement. Database/filesystem buffers may be warm. No protected-byte, integrated-host, browser, web-UID or support-performance claim. |
| Local M-06a LMS metadata and identities | Both native engines above pass absent/healthy/unavailable/malformed gateway decisions, whole-parent refusal, anonymous owned/ambiguous-root concealment and positive ownership/named-recipient controls. Exact state and owned cleanup pass. Direct metadata distinguishes unavailable 503 from clean denial; earlier Reader content and binary gates retain their own contracts. | Synthetic gateway through real Library adapter and WordPress/Core/database. Request-stable readiness cache is reset/restored only between simulated requests. No installed host, same-request transition or live-data census is inferred. |
| Native source/functions | Focused author/relationship/read/TOC/cache/workspace/deletion/locking protocols have both-engine records. Author context and staging persistence pass WordPress 7.1.3/PHP 8.2.34 on MySQL 8.0.45/MariaDB 10.11.18, including native 0/1 acknowledgments, complete postimages and readback faults. Focused filesystem faults also pass under UID 1000 with capabilities dropped. Avatar/biography Core-function tables retain PHP 8.2.34/8.5.11 records. | Source-mounted CLI/root SQL proof and unprivileged synthetic-provider fixtures do not establish actual BuddyPress/provider, web-UID, physical-session, packaged or installed behavior. |
| Local M-06b/M-07 installed composition | The initial frozen 1.7.135 archive passes fresh WordPress 7.1.3/MySQL 8.0.45 HTTPS root/PHP 8.2.34 and `/cms`/PHP 8.5.11 rows with actual host 1.1.734, BuddyPress 14.5.2 and Connect 0.1.2. Current grants/revocation, protected working/published delivery, gateway outage/absence/inverses and private 100-row metadata budgets pass. Chromium 151 desktop/phone catalogue/detail/reload journeys pass within five seconds, without external requests or page script errors. | UID 33 and synthetic provider responses; default object cache. These are local installed/navigation checks, not physical Android/PWA, every-provider or public-support claims. The final M-08b archive changes only the dependency-inventory fingerprints; every other entry's bytes and modes match. These M-07 runs retain their initial archive identity. |
| Local M-08b frozen package | Final 1.7.135 archive `fe1fd608e1b20caae09f318137e628fc52a8693aa96fda884ac32b8f09e4684f` passes all four installation states and full WordPress 7.1.3 migration/restore rows on PHP 8.2/MySQL, PHP 8.5/MySQL and PHP 8.2/MariaDB. The primary row includes real authenticated canonical saves, image selection, refusal/recovery and Chromium navigation. | Pinned CLI PHP 8.2.33/8.5.9, web PHP 8.2.34/8.5.11, MySQL 8.0.45/MariaDB 10.11.18; CLI UID 0 and verified web storage UID/GID 33. Synthetic data/providers and independent disposable databases; no deployment or broader physical-device/provider/public-support claim. |
| Installed delivery | Fresh guarded dev acceptance verifies an authenticated GCM PDF and real PDF canvas, three complete canonical captions, three quarantine refusals and a video byte range. Temporary authentication is revoked and the original guard restored. Earlier English LMS playback/caption observations remain historical. | Representative dev delivery plus exact production artifact/state parity does not establish current health of every provider or physical Android/PWA behavior. |
| Bibliographic translations | September 2026 records establish paired release of independent document translations, multilingual descriptors and attachment delivery. The active [interface contract](RESOURCE_TRANSLATION_IMPLEMENTATION_CONTRACT.md) remains. | Former pre-deployment notes are superseded. Later legacy storage conversion and current M-03 disposition have separate evidence. |
| Hosted CI | Local and installed receipts record their own results. | Historical account/runner restrictions are neither a current code failure nor a CI pass. |

Detailed command history, source/artifact hashes, failed setup diagnostics,
recovery evidence and correction chronology stay in maintainer receipts/ledger.
The table deliberately avoids a second release-by-release history.

## Reproducible acceptance rows

| Command | Scope |
| --- | --- |
| `npm run test:migration-rehearsal` | WordPress 7.1.3/PHP 8.2/MySQL full packaged migration/restore. |
| `npm run test:migration-rehearsal:php85` | WordPress 7.1.3/PHP 8.5/MySQL packaged row. |
| `npm run test:migration-rehearsal:mariadb` | WordPress 7.1.3/PHP 8.2/MariaDB packaged row. |
| `npm run test:migration-rehearsal:wp69` | Historical WordPress 6.9.6/PHP 8.2/MySQL row. |
| `npm run test:browser-smoke` | Primary full packaged row plus Chromium catalogue/REST and canonical saves. |
| `npm run test:editor-save:browser` | Focused packaged upgrade/readiness/restore and authenticated canonical editor journey. |
| `npm run test:eink:browser` | Synthetic display-store, embedded/neutral, portals and actual EPUB/PDF rendering. |
| `npm run test:reader-pdf:browser` | Synthetic actual-PDF sizing/controls in the reader shadow host. |
| `npm run test:reader-djvu:browser` | Synthetic actual-DjVu drawing, selection, search, rotation and error in the reader shadow host. |
| `npm run test:reader-location:browser` | Synthetic PDF preload/scroll and protected/EPUB recipient-location sharing. |
| `npm run test:cover-fetch:native` | PHP 8.2 cURL/TLS and real Core URL/error helpers against an owned isolated HTTP(S) peer; no database/external provider. |
| `npm run test:library-bootstrap:browser` | Built-app loading, editor destinations, discussion mutations and the dark-mode canvas on light and coordinated host pages, against synthetic loopback APIs. |
| `npm run test:related-editions:browser` | Reader edition controls with generated EPUB, current links, responsive geometry, focus and Escape. |
| `npm run test:source-subtitle-revision-rehearsal` | Focused paired source-caption revision, immutable predecessor, recovery and current-authority protocols. |
| `npm run test:youtube-conversion-cli-rehearsal` | Registered source-bootstrap conversion/recovery on fresh pinned engines. |
| `npm run test:reconciliation-youtube-rehearsal` | Selected reconciliation with real SDK models and synthetic responses. |

The focused editor row does not replace the full release matrix. The historical
`FL_MIGRATION_REHEARSAL_SCOPE=youtube-upgrade` runs have narrower scope than the
full commands. Editorial and file-command source runners retain their explicit
scope variables. Run only affected native protocols per repair, then the required
matrix once on the frozen closure/release candidate.

For a new fixture's first qualification, opt-in
`FL_EDITORIAL_COMMAND_REHEARSAL_RETAIN_FAILED_ENGINE=1` or the file-command
runner's `FL_FILE_COMMAND_REHEARSAL_RETAIN_FAILED_ENGINE=1` retains its failed
disposable engine and private connection file for diagnosis. Reused runs are
diagnostic; final acceptance starts with fresh databases. Remove the recorded
Compose project and volumes, then its private connection file and log, after
diagnosis. Success always performs ordinary cleanup. The focused file-command
scope `item-policy-reads` reuses the required-read fault helper; its transaction
probe belongs outside the application-read write census.
The independent `item-lms-policy` scope exercises normalized external authority
without replaying the wide-tree SQL matrix. Its gateway is a fixture, not an
installed host implementation; the final M-06a candidate retains both-engine
qualification for both scopes.

The `source-subtitle-revisions` source scope has fresh WordPress 7.1.3/PHP
8.2.34 evidence on MySQL 8.0.45 and MariaDB 10.11.18 for immutable predecessors,
prepared authority, current staff/grant checks and receipt/cancellation ordering.
The fixture uses synthetic provider ports and root with read-only source mounts;
installed provider, service-UID and browser acceptance remain separate.

The `item-read-sql` scope now also qualifies 100 private named grants with two
ready protected-PDF metadata rows per item. The exact-package private protocol
adds seventeen independent PHP bootstraps per engine; required Core widget,
cron and transient setup precedes the unchanged-state census. Measured requests
write nothing. The original public list/detail, immutable text, readiness and
100/1,000-record search/filter cases remain covered. This CLI fixture uses root
with read-only inputs; protected bytes, integrated/browser performance, web UID
and future large ingestion retain separate acceptance.

The native cover-fetch row proves address pinning, TLS/hostname verification,
redirect revalidation, decoded-size and transfer bounds. Neutral use requires
PHP cURL/libcurl 7.59+, DNS and direct egress; configured proxies and
`WP_HTTP_BLOCK_EXTERNAL` are refused. DNS lookup is not pre-empted by the transfer
deadline. Installed host proxy, actual images/decoder, attachment database,
provider and web-UID behavior retain their own proof.

The `public-cache-completion` source scope proves real option effects and two
native connections on both engines using the default object cache. Root-mounted
source proof does not establish a persistent-cache deployment or web UID.
Shared schema seeds and owned constructor writes are preconditions, not effects
to adopt after an unexplained failure. Retained diagnostic runs remain diagnostic.

Reader source-only rows use installed Playwright Chromium and synthetic data.
The location row may use a separately configured `READER_BROWSER_TOOLCHAIN` for
esbuild/jszip; private evidence location is explicit. Authentication tracing stays
disabled before login and credentials remain outside artifacts.

## Remaining support limits

Physical Android/PWA native selection widgets, touch dragging/swiping and Onyx
visibility/ghosting remain unverified. React-first loading, phone/tablet layout,
e-ink controls and actual PDF/EPUB rendering have their recorded synthetic rows;
they do not establish hardware refresh behavior or every browser version.

Real provider/OAuth readiness, original bytes, optional decoder capability and
full-form cross-system atomicity keep their own authority and evidence. Current
fail-closed behavior and deliberate retained originals remain required. The last
recorded development hold is an operational readiness condition to reprobe before
promotion; this document does not declare its present availability.

A final release uses exact accepted bytes and recovery/readiness gates. Applicable
neutral/integrated rows qualify current capabilities; new workspace, remote-source,
container and detached-client features gain their rows in their introducing phase.

# Disposable MCP editor HTTPS fixture

`run.sh` tests one already-built Free Library archive inside a fresh WordPress
7.1.3, PHP 8.2 or 8.5, and MySQL 8.0.45 environment. It binds HTTPS to loopback,
uses an isolated Docker Compose project and private runtime volume, and removes
that project's containers, volumes, networks, and image when it exits. It does
not contact Google or another live provider.

The default command keeps the existing native Application Password lane:

```sh
FL_MCP_EDITOR_PLUGIN_ZIP=/absolute/path/free-library.zip \
FL_MCP_EDITOR_PLUGIN_SHA256=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef \
tests/integration/mcp-editor/run.sh --php=8.2
```

The two Connect inputs are optional and paired. Leaving both unset runs the
native lane unchanged. Supplying only one, a relative path, a symlink, a
non-regular file, or a mismatched digest stops before Docker is queried.

To opt into the actual MCP Connect OAuth lane, provide a separately built,
immutable runtime ZIP and its SHA-256 digest:

```sh
FL_MCP_EDITOR_PLUGIN_ZIP=/absolute/path/free-library.zip \
FL_MCP_EDITOR_PLUGIN_SHA256=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef \
FL_MCP_EDITOR_CONNECT_ZIP=/absolute/path/wp-mcp-connect-runtime.zip \
FL_MCP_EDITOR_CONNECT_SHA256=abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789 \
tests/integration/mcp-editor/run.sh --php=8.2
```

Replace the sample digest values with the actual SHA-256 values of the two
archives.

Use `--php=8.5 --oauth-subpath=/cms` for the complementary subdirectory OAuth
row. Native acceptance still runs at the root first. The OAuth overlay changes
the canonical site path while retaining the same loopback HTTPS origin, port,
database and exact plugin archives. The fixture forwards the declared discovery
and issuer paths explicitly; it does not rely on root-only rewrite assumptions.

The Connect archive must contain exactly one top-level `wp-mcp-connect/`
directory with `wp-mcp-connect.php`, `src/`, `vendor/autoload.php`, and
`composer.lock`. Build the vendor tree with development dependencies omitted.
The stager verifies each exact ZIP digest, rejects unsafe paths, symlinks,
duplicate or colliding names, special files, unsupported compression, excess
size, and malformed runtime inventory, then records a tree digest and makes the
staged source read-only. The optional OAuth files are added to the frozen
fixture hash only when both Connect inputs are present.

The runner first completes the native acceptance against the original Compose
configuration. It replaces the exact native fixture approval seam with the
OAuth lane's independently controlled fixture seam, mounts the staged Connect
tree read-only, installs the fixture MU plugin before WordPress loads the active plugin, activates the real
Connect plugin, and explicitly runs `wp --user=fixture-admin mcp-connect
provision`. The OAuth acceptance issues real local authorization-code/PKCE
tokens and exercises the registered Library MCP resource over the same
loopback HTTPS origin and fresh database. It checks scoped reads and writes,
share-secret redaction, protected-media capabilities, and the bounded Drive
upload forwarding route. Private-PDF staging and replay exercise the same native
pending version while issuing separately bound local upload capabilities;
missing import scope and grant revocation deny further effects. The upload
transport uses fixture-only Google HTTP responses, in one exact order for each
request. An ordinary upload goes into the closed upload folder, which the first
one creates, as an empty placeholder whose default domain grant must be removed
before its session opens. This proves the application route and native pending
record without claiming a live Google authorization or transfer. PDF
processing/finalization, the subtitle and resource archive folders and YouTube
transport acceptance are separate checks.

The optional composition lane additionally requires all three inputs:
`FL_MCP_EDITOR_NETWORK_ZIP`, `FL_MCP_EDITOR_NETWORK_SHA256` and
`FL_MCP_EDITOR_BUDDYPRESS_ZIP`. The host uses its rootless release archive;
BuddyPress is pinned to 14.5.2 with SHA-256
`36c0cd4bb1fc36b35f04453e4ff1d4ccd3c85371789895ff37057108bfd5cca3`.
Composition requires the Connect pair above. All inputs are snapshotted and
validated before any Docker query. The host parser is frozen from its owning
installed-publication fixture, and every executed composition PHP fixture is
included in the fixture digest.

After native and standalone OAuth acceptance, the runner retains the same owned
database, TLS origin and immutable Library/Connect packages. It enables the
composition flag in fresh WordPress/CLI processes, mounts host and BuddyPress
read-only, installs the real BuddyPress schema/components and activates host.
The approval function must come from host, with no fixture replacement.
The composition tests use real group membership and management relationships,
course ownership and translator assignments, plus actual OAuth MCP requests and
cookieless signed-media requests. They distinguish live native permission loss
from OAuth-grant revocation. No provider account or production data is used.

Archive/stager regression checks are `python -m unittest discover -s
tests/integration/mcp-editor -p test_stage.py`, Ruff check/format, shell syntax,
ShellCheck and `mypy --check-untyped-defs --follow-imports=silent` for the two
Python files. Installed acceptance is a separate gate.

Provider and OAuth credentials stay inside the fixture's private runtime
volume. The runner does not print command output directly; its receipts contain
fixed assertion labels and artifact hashes. OAuth upload capabilities expire
with their issuing access credential. The fixture completes its bounded transfer
within that lifetime and does not test upload renewal. The lane does not test
live Google authorization, external account behavior, deployment, or production
data. Keep the supplied ZIPs and fixture run disposable; the runner owns and
removes only the generated Compose project and exact generated image.
When an evidence directory is supplied, the runner retains the immutable fixture
source before credentials are created, together with the sanitized receipts.

Set `FL_MCP_EDITOR_BROWSER_SMOKE=1` to add desktop/phone catalogue, detail and
canonical reload checks against the same package. The runner preflights the
locked Playwright module and installed Chromium before Docker setup. It removes
the native approval test seam before neutral browsing, then checks the optional
subpath and real composition when those inputs are supplied. One public synthetic
marker and a published shortcode page are explicitly prepared by trusted CLI;
fresh plugin activation intentionally creates no page. A new WordPress process
flushes routes after that mount is persisted. Protected setup/adoption remains a
separate installation-matrix journey. Browser requests stay on the owned loopback
origin, including observed service-worker requests. The ephemeral Chromium
process admits only the generated localhost certificate's public-key fingerprint;
context HTTPS checks remain enabled and host trust stores are untouched. The
native HTTPS lane verifies its private CA separately. A fixed
five-second first-catalogue-ready cap uses the first matching DOM frame in the
page's navigation clock; the separate assertion time includes test polling.
Finite timing receipts contain no URLs or response data. This is local synthetic
evidence. Screenshots
stay in the private evidence directory when one is supplied.

Composition also checks real unavailable/absent host authority against old
working GET/HEAD and published GET URLs, exact five-option inverses and healthy
recovery. It uses the current migration-pending flag for the bounded unhealthy
state: lowering the schema version makes host mark further migrations pending
on boot. Published reader-asset HEAD follows the host's existing GET-only policy
and is checked as an unsupported method separately from authority faults.
Its two in-process 100-row private-page samples have fixed query, fan-out,
latency, payload and heap caps. They use protected-PDF metadata, not file bytes;
independent-request and future ingestion-scale evidence remain separate.

For a new fixture's first calibration only,
`FL_MCP_EDITOR_RETAIN_FAILED_ENGINE=1` preserves its exact failed project and
private runtime directory. A supplied evidence directory receives a private
`diagnostic-runtime.json` pointer; it contains paths, not credentials. Reused
runs are diagnostic. Check schema stability before and after diagnosis, then
remove that exact project's containers, named volumes, network, generated image
and private directory. Final acceptance starts from a fresh database; success
always performs the normal cleanup.

When Docker's automatic address pools are exhausted, the paired
`FL_MCP_EDITOR_DEFAULT_SUBNET` and `FL_MCP_EDITOR_INGRESS_SUBNET` inputs select two
unused, disjoint `/28` networks inside `198.18.0.0/15` for this fixture only.
Check existing Docker networks and host routes before choosing the pair. The
ordinary unset case retains automatic allocation.

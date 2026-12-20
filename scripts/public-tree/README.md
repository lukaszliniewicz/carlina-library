# Public-tree export

`export.mjs` builds the public source tree from a **committed ref** into a
directory you name. It never reads file content from the working tree: the tree
is enumerated with `git ls-tree` and read with `git cat-file` at that commit, so
uncommitted edits and untracked files cannot leak into an export.

```sh
node scripts/public-tree/export.mjs /path/outside/the/repo/public-tree HEAD
```

The ref defaults to `HEAD`. The destination must be empty and outside the
repository. Re-running the checks against an exported tree works too:

```sh
node scripts/public-tree/export.mjs --check /path/to/an/exported/tree
```

`--check` also verifies `PUBLIC-TREE-MANIFEST.json` when it is present.

## What decides the contents

Two layers decide what is left out:

- **The document classification** (`docs/inventory/public-source-boundary.v1.json`,
  ADR-0024) is read from the same commit and is the source of truth for
  documentation surfaces. Every path classified `private_operator`,
  `private_historical` or `mixed_requires_projection` is excluded;
  `public`, `public_runtime_document` and `public_template` paths stay.
  The replacement relationships are checked as well: each private source must
  be excluded and each public template must be present. Today that means
  `ENVIRONMENT.md` and `DEPLOYMENT.md` are replaced by
  `docs/templates/ENVIRONMENT.md.example` and
  `docs/templates/DEPLOYMENT.md.example`, the root `AGENTS.md`,
  `IMPLEMENTATION_LEDGER.md`, `docs/archive/`, `deploy.ps1`, `deploy-dev.ps1`,
  `scripts/retained-artifact.ps1` and `tests/retained-artifact-contract.ps1`
  stay private. An `exclude.txt` entry that would drop a path the
  classification calls public fails the export.
- **`exclude.txt`** covers what the classification does not: internal agent
  instructions (`AGENTS.md` anywhere, `CLAUDE.md`), assistant state, built or
  packaged output, and rehearsal fixtures that bind a private host
  sibling checkout.

The private content checks live in `private-patterns.json`, beside this script.
That file is itself excluded from the export, so an exported tree carries the
public tooling and its lists but not the maintainer-specific patterns.

## Integration lanes that need a private sibling checkout

The Library's host rehearsals run against a sibling `../iarf_network`
checkout (`run-editorial-command-rehearsal.sh` mounts
`${PROJECT_ROOT}/../iarf_network/wp-content/plugins/iarf-network`; the
installed-publication control and packaged matrix refuse to start without a
host Git checkout). Those are private-checkout lanes:

- `tests/integration/network-*`, `tests/integration/language-registry-save*`
  and `tests/integration/lms-resource-translation-pair.test.php` are excluded;
  the exported `package.json` drops scripts that name an excluded path.
- The harness runners themselves stay. The CI shellcheck job checks them, they
  are ordinary source, and a host scope refuses to run with a clear message
  when its fixtures are absent. They are not run by `npm test`.

## Guards

The export fails when the finished tree contains:

- an excluded path (a classification-private path or an `exclude.txt` match);
- a personal home path: a POSIX home directory, a Windows user-profile folder,
  a macOS user folder, or a named tilde-user path (a bare `~/` names no one);
- an email address that is not in a reserved documentation domain
  (`example.com/org/net`, `.test`, `.invalid`, `.example`, `.localhost`,
  `.local`), is not URL userinfo, is not a gettext placeholder, is not
  allow-listed in `allowed-emails.txt`, and is not in a file that reproduces
  upstream licence contacts (lockfiles, third-party notices, licence texts);
- an absolute symlink, or a relative one resolving outside the tree;
- a hit from `private-patterns.json`, which lists the maintainer's private
  host names, server accounts and storage paths. That file stays in the
  maintainer repository and is not exported.

`iarf` itself is not forbidden. Identifiers such as `iarf_network`,
`iarf://` resource URIs, `iarf:` event names and `iarf.net` are documented
compatibility names and product references.

`allowlist.txt` exempts reviewed paths from the home-path checks (generated
wasm glue and checker fixtures that name the forbidden forms on purpose); a
leading `!` exempts a path from every content check, which is reserved for this
checker and its own fixtures.

## Guard on every push

`guard.mjs` applies the same generic checks to a working tree and to the
commits a push adds, including their messages:

```sh
node scripts/public-tree/guard.mjs --tree [<dir>] [--range <base>..<head>] [--identity] [--patterns <file>]
```

`--tree` checks tracked files in a Git work tree (every file in a plain
directory such as an export). `--range` checks each commit's message and the
lines it adds, so a value added and removed in the same push is still caught;
a zero base (a new branch) checks the commits no remote-tracking ref reaches,
ignoring a remote-tracking ref at the pushed head itself.
`--identity` additionally requires the author and committer to be listed in
`allowed-identities.txt` and the message to carry no AI attribution.
`--patterns` applies a private-patterns document (the same format as
`private-patterns.json`); a missing or invalid file is a failure. The report
names the rule and a masked excerpt, never the matched value.

The tracked pre-push hook (`npm run hooks:install` sets
`core.hooksPath=scripts/hooks` for this clone; an existing hooks setup is
left unchanged with a note on chaining the guard) runs the guard with
`--identity` and `--patterns` only when it finds a private-pattern source:
`$CARLINA_PRIVATE_PATTERNS` or the sibling `../free_library_ops` checkout.
Without one it runs the generic checks alone and says so. If a source is
expected but the file is unusable, the push is refused.

CI (`.github/workflows/quality.yml`, public repository only) runs `--tree` and
`--range` without `--identity` or `--patterns`: outside contributors commit
under their own addresses, and the private patterns never leave the
maintainer's workstation.

## Manifest

After the guards pass, `PUBLIC-TREE-MANIFEST.json` is written into the export:
the schema version, the source ref and commit, and for every exported file its
path, mode, size and SHA-256 (symlinks record their target). The manifest does
not list itself. Exports are reproducible: no timestamp is recorded.

## Decisions

- `free-library/build/` ships. It is tracked runtime output the plugin needs
  (compiled JS/CSS, reader fonts, PDF.js wasm), not a disposable artefact; the
  disposable outputs (`dist/`, `release/`, `out/`, `coverage/`) are excluded.
- The tests run directly with
  `node --test scripts/public-tree/public-tree.test.mjs scripts/public-tree/guard.test.mjs`;
  the npm entries are `export:public`, `guard` and `hooks:install`.

## Updating the public repository

1. Run the acceptance script on the commit before exporting it to the public
   clone: `scripts/public-tree/acceptance.sh`. It exports the ref (HEAD by
   default) and runs every `run:` step of each job in
   `.github/workflows/quality.yml` in a clean copy of the export, printing one
   line per step and a summary. Steps that need GitHub-only facilities are
   skipped and listed, and a local Node or PHP that differs from a matrix entry
   is reported. Name jobs to narrow a run while iterating, for example
   `scripts/public-tree/acceptance.sh HEAD node-contracts`.
2. Export a commit to a new, empty directory and run `--check` on it.
3. Review the manifest and the exclusion summary.
4. In a clone of the public repository, replace everything except `.git` with
   the export (`rsync -a --delete --exclude=.git export/ clone/`), read
   `git status` and the diff, and commit as the maintainer.

# Public tree guard

`guard.mjs` keeps this public repository free of material that must not be
published: personal home paths, non-public email addresses, symlinks that
leave the tree, maintainer-specific host and account patterns, and AI
attribution in commit messages. It checks a working tree and the commits a
push adds, and `.github/workflows/quality.yml` runs it on every pull request
and push.

```sh
node scripts/public-tree/guard.mjs --tree [<dir>] [--range <base>..<head>] [--identity] [--patterns <file>]
```

`--tree` checks a working tree: tracked files only inside a Git work tree, every
file in a plain directory. `--range` checks every commit in the range: its
message and the lines it adds, so a value added and removed in the same push is
still caught. A base of forty zeros (a new branch) checks the commits no
remote-tracking ref reaches, except a ref at the pushed head itself (a
checkout of the push has one), or the whole history when nothing else is
published. `--identity` additionally requires the author and committer
addresses to be listed in `allowed-identities.txt` and the message to carry no
AI attribution. `--patterns` applies the checks of a private-patterns
document; an unreadable or invalid file is a failure, never a silent skip.

The report names the commit, file and line or message line, and the rule, and
masks the matched value so a CI log does not republish it. Exit status 0 is
clean, 1 is a finding or unusable input, and 2 is a usage error.

## What it checks

- **Personal home paths**: a POSIX home directory, a Windows user-profile
  folder, a macOS user folder, or a named tilde-user path (a bare `~/` names
  nobody).
- **Email addresses** that are not in a reserved documentation domain
  (`example.com`, `example.org`, `example.net`, `.test`, `.invalid`,
  `.example`, `.localhost`, `.local`), not URL userinfo, not gettext
  plumbing, not listed in `allowed-emails.txt`, and not in a file that
  reproduces upstream licence contacts (lockfiles, third-party notices,
  licence texts).
- **Symlinks**: an absolute target, or a relative one resolving outside the
  tree.
- **Private patterns** when `--patterns` is given: the maintainer's host
  names, accounts and storage paths.

`iarf` itself is not forbidden. Identifiers such as `iarf_network`, `iarf://`
resource URIs, `iarf:` event names and the organisation's public site are
documented compatibility names and product references.

`allowlist.txt` exempts reviewed paths from the home-path checks (generated
wasm glue and checker fixtures that name the forbidden forms on purpose); a
leading `!` exempts a path from every content check, which is reserved for the
guard and its own fixtures.

## Guard on every push

The tracked pre-push hook runs the guard on the tree and on each pushed range.
When it finds a private-pattern source (`$CARLINA_PRIVATE_PATTERNS`, or a
`free_library_ops` checkout beside this one or beside the main checkout of a
worktree), it adds `--identity` and `--patterns`, so author identities, AI
attribution and the private patterns are checked too. Without one it runs the
generic checks alone and says so; if a source is expected but the file is
unusable, the push is refused. The CI job runs the generic checks only.

```sh
npm run hooks:install
```

sets `core.hooksPath=scripts/hooks` for this clone; an existing hooks setup is
left unchanged, with a note on chaining the guard.

CI runs the guard without `--identity` or `--patterns`: outside contributors
commit under their own addresses, and the private patterns never leave the
maintainer's workstation.

## Tests

```sh
node --test scripts/public-tree/guard.test.mjs
```

The npm entry is `test:public-tree-guard`, part of `npm test`.

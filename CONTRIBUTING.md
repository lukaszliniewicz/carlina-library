# Contributing to Carlina Library

Carlina Library is free software under the GNU General Public License
version 2 or later (see [LICENSE](LICENSE)). Contributions are accepted
under the same licence: by sending a change you confirm that you have the
right to submit it and agree that it is licensed under GPL-2.0-or-later.

## Getting set up

You need Node.js 22.22.2 or later in the 22 series, 24.15 or later in the
24 series, or 26 or later; PHP 8.2 or later, with its `php-cgi` program for one
of the PHP tests (set `PHP_CGI` to its path if it does not lie beside `php`); and
Composer.

```sh
npm ci
composer --working-dir=free-library install
composer --working-dir=tools/phpstan install
composer --working-dir=tools/phpcs install
```

## Building and testing

```sh
npm run build            # production assets into free-library/build
npm test                 # the JavaScript and PHP contract and regression suites
npm run quality          # formatting, lint, types, cycles, production and open-source audits
npm run check:phpstan
npm run check:phpstan:strict
npm run check:phpcs
npm run zip              # the installable plugin archive
```

Please add a test for a behaviour change, on the PHP side or the JavaScript
side as appropriate, and run the focused checks for the surface you touch
before the aggregate ones. Baselines in `docs/inventory/` record existing
debt and must not grow.

Releases are cut by tag in the public repository;
[docs/RELEASING.md](docs/RELEASING.md) describes the release workflow and how
to verify a download.

## Changing dependencies and licences

When a shipped dependency changes (a non-development entry in
`package-lock.json`, or `free-library/composer.lock`), regenerate the
lock-derived inventory and review the result. A development-only update or a
version bump of the project itself leaves it current:

```sh
npm run inventory:third-party
npm run audit:open-source
```

New dependencies must be compatible with GPL-2.0-or-later. Update
[the notices](free-library/THIRD_PARTY_NOTICES.md) with the licence and
attribution of anything added, and keep any bundled licence texts with it.
Apache-2.0 components are compatible with GPL-3.0, not GPL-2.0-only, so a
distribution that includes them is conveyed under GPL-3.0 or later.

## Conduct

Be decent: discuss the work, not the person, and assume good faith. I
moderate this repository and may hide or block content or accounts that
harass, spam or abuse others.

## Names and marks

Organisation names and logos are not part of this product. They appear only as
compatibility identifiers, for example the `iarf_*` names kept for existing
installs and integrations, and nothing here grants a trade-mark right. The
product is Carlina Library.

## Support

Support is best effort from one maintainer, and only the latest release is
supported. For a problem that is not a security issue, open an issue with
the version, the steps to reproduce it and what you expected instead. For a
security issue, follow [SECURITY.md](SECURITY.md).

## Sending changes

Open a pull request against the default branch with a short description of
what changed and why, the checks you ran, and a screenshot for a user
interface change. Keep each change to one concern where you can.

Every change, mine included, arrives by pull request, and the CI checks must
pass before it merges. One of them is the public tree guard
(`scripts/public-tree/README.md`), which refuses personal home paths,
non-public email addresses and symlinks that leave the tree, in files and in
the lines each commit adds. `npm run hooks:install` runs the same guard before
each push.

# Releasing Carlina Library

Releases are published from the public repository,
[lukaszliniewicz/carlina-library](https://github.com/lukaszliniewicz/carlina-library).
Development happens there too: changes arrive through pull requests, and a
release is cut by tagging the merged commit.

## Cutting a release

1. Set the version in the plugin header and the `FREE_LIBRARY_VERSION`
   constant in `free-library/free-library.php`, and in `package.json`.
2. Commit that change and tag it `v<version>` (for example `v1.7.183`).
   The tag must match the plugin header version exactly, or the release
   workflow refuses to run.
3. Push the tag. The [Release workflow](../.github/workflows/release.yml)
   checks it out fresh and builds it.

A maintainer can also run the workflow by hand from the Actions tab, giving an
existing tag.

The theme has a version of its own, in `theme/carlina-library-app/style.css`.
Raise it when the theme changes.

## What CI publishes

The workflow runs `npm ci`, installs the locked Composer dependencies,
builds and verifies the plugin archive with `npm run zip`, and attaches these
files to a GitHub release:

| File                         | What it is                                                                    |
| ---------------------------- | ----------------------------------------------------------------------------- |
| `free-library.zip`           | The installable plugin archive built from a fresh checkout of the tag.        |
| `carlina-library-app.zip`    | The theme for a site that is only a library, from the same tag.               |
| `SHA256SUMS.txt`             | SHA-256 checksums of the ZIPs and the SBOM.                                   |
| `free-library.sbom.cdx.json` | A CycloneDX software bill of materials for the npm and Composer dependencies. |

The ZIPs and the SBOM also carry a build-provenance attestation signed by the
workflow.

## Verifying a download

Download the files from the release into one directory, then check the
checksums:

```sh
sha256sum -c SHA256SUMS.txt
```

On macOS, where `sha256sum` is not installed, use
`shasum -a 256 -c SHA256SUMS.txt` instead.

To check that the ZIP was built by the release workflow in this repository:

```sh
gh attestation verify free-library.zip --repo lukaszliniewicz/carlina-library
gh attestation verify carlina-library-app.zip --repo lukaszliniewicz/carlina-library
```

The attestation proves where the file was built; the checksum proves it is the
file that was published.

## Rehearsals in CI

The slowest steps of the local release gate are the packaged migration
rehearsals, the two structural rehearsals and the remote-sources rehearsal.
They run in the public repository's "Release rehearsals" workflow as separate
jobs, one per gate step. I start it by adding the `release-rehearsals` label
to a pull request. It runs again on every push while the label stays, and I
can also run it by hand from the Actions tab on any branch.

Every job checks out the pull request head itself, not GitHub's merge commit,
so a run tests exactly the commit it names. One job builds the release archive
exactly as the gate does and uploads it with its SHA-256. Each migration job
downloads it. Every job runs the same command the gate runs, and keeps its log
as an artefact whether it passes or fails.

When a run is green, the gate can take it as evidence:

```sh
scripts/release-gate.sh --out tmp/gate --ci-run <run-id>
```

The gate verifies with `gh` that the run is a completed, successful "Release
rehearsals" run whose head commit has the same tree as `HEAD`. A release pull
request is squash-merged, so its commit differs from the pull request head
even when the content is the same, and the tree is what is compared. It then
records every step with a successful job of the same name as passed by CI
instead of running it; the other steps still run locally. A run it cannot
verify stops the gate with a usage error. Without `--ci-run` I run everything
locally, which is the path for hot fixes and when CI is unavailable.

## Dependencies

[`.github/dependabot.yml`](../.github/dependabot.yml) asks Dependabot for weekly
npm, Composer and GitHub Actions updates, with minor and patch updates grouped.
A dependency pull request still has to pass the normal checks before it is
merged.

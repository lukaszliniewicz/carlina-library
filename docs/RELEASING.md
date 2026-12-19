# Releasing Carlina Library

Releases are published from the public repository,
[lukaszliniewicz/carlina-library](https://github.com/lukaszliniewicz/carlina-library).
The source lives in the maintainer's repository and reaches the public one as
an exported tree; this page describes only what happens once it is there.

## Cutting a release

1. Set the version in the plugin header and the `FREE_LIBRARY_VERSION`
   constant in `free-library/free-library.php`, and in `package.json`.
2. Commit that change and tag it `v<version>` (for example `v1.7.183`).
   The tag must match the plugin header version exactly, or the release
   workflow refuses to run.
3. Push the tag. The [Release workflow](../.github/workflows/release.yml)
   checks it out fresh and builds it.

A maintainer can also run the workflow by hand from the Actions tab, giving an
existing tag. In the maintainer's private repository the workflow is skipped.

## What CI publishes

The workflow runs `npm ci`, installs the locked Composer dependencies,
builds and verifies the plugin archive with `npm run zip`, and attaches these
files to a GitHub release:

| File                         | What it is                                                                    |
| ---------------------------- | ----------------------------------------------------------------------------- |
| `free-library.zip`           | The installable plugin archive built from a fresh checkout of the tag.        |
| `SHA256SUMS.txt`             | SHA-256 checksums of the ZIP and the SBOM.                                    |
| `free-library.sbom.cdx.json` | A CycloneDX software bill of materials for the npm and Composer dependencies. |

The ZIP and the SBOM also carry a build-provenance attestation signed by the
workflow.

## Verifying a download

Download the three files from the release into one directory, then check the
checksums:

```sh
sha256sum -c SHA256SUMS.txt
```

On macOS, where `sha256sum` is not installed, use
`shasum -a 256 -c SHA256SUMS.txt` instead.

To check that the ZIP was built by the release workflow in this repository:

```sh
gh attestation verify free-library.zip --repo lukaszliniewicz/carlina-library
```

The attestation proves where the file was built; the checksum proves it is the
file that was published.

## Dependencies

[`.github/dependabot.yml`](../.github/dependabot.yml) asks Dependabot for weekly
npm, Composer and GitHub Actions updates, with minor and patch updates grouped.
A dependency pull request still has to pass the normal checks before it is
merged.

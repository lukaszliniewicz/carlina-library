# ADR-0139: Optional Poppler PDF previews

- Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
- Date: 2026-10-17

## Context

The shared PDF-preview helper rasterizes at 300 DPI before reducing each page to
600 pixels wide. A bounded synthetic pilot supports a substantially cheaper
Poppler path. A subsequent compatibility probe finds different rotated-page
scaling and differing CropBox behavior; changing the executable alone would not
preserve the preview contract.

## Decision

One passive adapter prepares and renders local PDF pages using optional Poppler
`pdfinfo` and `pdftoppm` tools. It runs only within the existing authorized
PDF-preview operation. It grants no item, source, storage or provider authority,
registers no trigger and does not activate the dormant source worker.

Discover executable tools from an explicit server path or normal absolute binary
directories. An explicit `FREE_LIBRARY_PDFTOPPM_BINARY` value of `false` disables
the adapter. The tools must be siblings; an invalid explicit path does not fall
through to discovery. Require actual JPEG, colour-management and rotation flag
support. Readiness is an operation-local native proof, not a version claim.

A bounded metadata probe admits up to three complete page geometries. Differing
CropBox/MediaBox values, missing or ambiguous metadata, unsupported rotation and
oversized output geometry retain Imagick fallback. (ADR-0186 lets the covers of source files draw a page as far
as its CropBox; previews do not.) Do not add a PDF layout parser
or expose content clipped by the current renderer. Rotate before applying the
target width; return only complete RGB JPEG output with the admitted dimensions.
Poppler follows the document's ICC rendering intent; encoded bytes and colour
conversion need not match the older Imagick pipeline exactly.

Invoke only fixed argument arrays with absolute local inputs. Bound monotonic
wall time and both output streams, capture the first terminal status on PHP 8.2,
and close/reap every direct child, escalating TERM to KILL when required. Discard
native metadata, environment and diagnostics; none enters a browser response or
runtime log. The adapter creates no temporary files. The existing helper retains
preview naming, storage, partial results and cleanup ownership, and returns
finite errors without raw source paths or exception text.

Unavailable tools or unsuccessful native rendering retain the existing Imagick
path. A failed render disables Poppler for the remaining pages of that operation.
The existing item-version identity, revision, policy and published-reference
guards remain authoritative.

## Limits

The bounded child guarantee is direct-child supervision. It is not a process-tree
or uninterruptible-kernel guarantee, a memory sandbox or an end-to-end deadline
for the retained Imagick fallback. No new required dependency, hosted service,
database schema, job framework or periodical compositor is introduced. Local
fixture/render evidence and deployed capability remain separate.

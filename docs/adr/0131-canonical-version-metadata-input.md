# ADR-0131: Canonical media-version language and role inputs

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-15
Extends: ADR-0130's ordinary item admission boundary
Depends on: ADR-0073, ADR-0128

## Context

Ordinary media saves still accept the per-version `language` key and reinterpret
the `translation` role as `translated_document`. The declared REST schema does
not itself enforce ordinary full-form inputs. This leaves generic REST/MCP and
direct service callers with a second representation, and unknown roles can
silently become `main`. A reviewed installed census found canonical stored roles
and language codes, plus valid NULL language inheritance; no stored conversion is
required for the selected aliases. Detailed operational evidence stays in the
maintainer ledger.

## Decision

Active ordinary item nodes reject the presence of per-version `language`, even
when empty, NULL or accompanied by `language_code`. The shared pure admission
check returns `rest_legacy_version_language_input`, HTTP 400 and the exact
recursive field path. An explicitly supplied `version_role` must be one of
`main`, `dub`, `subtitle`, `transcript` or `translated_document`, as an exact
string; other values return `rest_invalid_version_role` with the same status and
path convention. Missing roles retain the existing operation's default.

The same check examines the complete supplied list before direct media-service
locking or effects. Item admission applies it within the existing four recursive
groups and depth limit. Terminal child detach/delete behavior is unchanged.
Opaque item/version metadata is neither inspected nor rewritten by this check.
It does not add a general version DTO or validate unrelated fields.

Ordinary writers remove legacy language-key and role-alias normalization.
Canonical `language_code` keeps its existing value normalizer. For an identified
same-item non-subtitle version, omission retains its stored language, including
NULL; explicit NULL remains inherited. Existing staged, new, foreign-reference
and subtitle rules remain distinct. A cross-item reference with an omitted role
requires a canonical current source role under its existing row-shape, authority
and lock proofs. A noncanonical admitted value produces the existing
source-changed conflict rather than being reinterpreted as `main`; malformed row
envelopes retain their existing failure codes.

Ordinary readers stop reinterpreting stored `translation` roles. Canonical
translated-document rows and response buckets retain their behavior, while edit
history can preserve an unrecognized stored value for explicit review. The
`translation` download request type and finite historical ID map remain under
ADR-0120; their resolver reads canonical roles. Explicit historical
reconciliation retains its converter.

The editor uses canonical version fields and strips the retired language key
from root and recursive submissions. Text-track controls keep their local
language value and convert it to `language_code` when constructing versions.
Existing canonical translated-document files retain their current review and
delivery behavior; this does not create independent translated editions or infer
a directed bibliographic relation.

## Limits and acceptance

Prove recursive and direct-service admission before effects, canonical role
persistence, NULL inheritance, current-source reference refusal and unchanged
opaque metadata. Retain existing policy, identity, transaction ownership,
reference coordination, subtitle history and partial-save guarantees. Broader
MIME/readiness normalization, orphan/reference review and historical
reconciliation remain separately scoped. Packaged/browser and installed acceptance are separate
from source and disposable native checks.

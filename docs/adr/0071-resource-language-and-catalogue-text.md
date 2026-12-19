# ADR-0071: Resource languages and catalogue text translations

- Date: 2026-10-01
- Status: Accepted
- Scope: Catalogue discovery and the existing item editor
- Supersedes: Only the language-availability semantics in ADR-0065

## Decision

Interface locale, translated catalogue text, and actual resource languages are
separate concepts. `lang` (legacy `content_language`) continues to select published
title/description overlays with fallback; it never filters catalogue membership.
`available_in` (legacy `language`) filters declared actual resource languages.
A translated catalogue listing alone cannot satisfy that filter or its facet.

The canonical `extra_data.bibliography_language_codes` array overrides the legacy
item language. An absent key permits the legacy `items.language_code` fallback;
a present empty, null or malformed value means unknown. Invalid legacy JSON has
no declared key and retains the legacy fallback. Canonical authoring admits at
most 20 language codes. Discovery admits only immediate string members, treats
canonical tags case-insensitively, and expands only those 20 positions; an over-limit
stored array is unknown and never admits an unbounded fallback. Custom canonical
language tags remain supported independently of the display-language registry.

Under the existing variant-player readiness gate, ready resource versions also
contribute language availability. Their source must satisfy the existing usable
source predicate (excluding blank, `0`, `null` and `undefined` placeholders), and
their replacement successor marker must be absent or non-positive. Draft, trashed and replaced
copies do not contribute. Media and subtitle coverage remains useful resource
availability; it is not a claim that a complete translated document exists.
List and disjunctive facets share these predicates and retain the policy, LMS
ownership, distinct-item counts and unavailable-error boundaries of ADR-0065.
The additive `resource_languages` response projection and catalogue badges use
the same declared source and eligible-version rules. Existing `available_languages`
remains a compatibility projection for catalogue text, SEO and player consumers.
No read runs DDL, repairs data, starts a worker or creates another authority.

## Presentation

Resource language is the prominent catalogue filter. Catalogue language is a
collapsed display preference with an explanation of title/description fallback.
Resource filtering does not depend on enabling catalogue-text localization.

The edit wizard keeps actual languages, source relations and translated-edition
creation together under Translations & editions. Relationships start empty until
explicitly added; source-file/scope and provenance fields are optional disclosures.
A new translated edition starts with a source summary and uses the ordinary
Details/Content steps before further bibliography editing. Catalogue text translations
are collapsed under Advanced options and load on demand. Their copy explicitly
states that they do not translate a file or create an edition. A target language
is chosen explicitly, with an inline decision protecting unsaved text on language
switch. LMS-owned
localizations remain read-only in Library and use the existing LMS workspace.

This does not deliver new interface language packs or the wider ecosystem
localization rollout. Library remains portable to neutral installations.

## Verification

Exercise absent, explicit empty, multilingual, malformed and over-limit language
metadata, published catalogue-only overlays, ready/draft/blank/replaced versions,
custom tags and duplicate language counts on disposable real engines. Preserve
shared query policy and stale-response behavior. Verify filter removal, browser
history, collapsed lazy loading, edition navigation and responsive presentation.
Local verification and production deployment are distinct records.

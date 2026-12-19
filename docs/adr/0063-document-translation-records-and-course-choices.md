# ADR-0063: Document translation records and course choices

- Date: 2026-09-17
- Status: Accepted; implemented locally, not deployed by this change
- Scope: Free Library documents and optional LMS resource placements

## Context

A translated catalogue label did not identify the language of the attached file.
The LMS already stored translated-document tracks, but its single attachment
mirror could replace the original source pointer when a translation was saved.
Language-blind reader/download selection and a shared translation-group UUID
were not sufficient to identify independent translations, source editions,
partial texts, or the particular reading approved for a course.

The agreed implementation is content management, not translation production.
There is no Carlina integration, import bridge, new storage provider, or document
generation engine in this decision.

## Decision

### Bibliographic identity

Each independently selectable document translation is an ordinary Library item.
A translated Book remains a Book, a translated Article remains an Article, and
translated slides remain Presentation Slides. Preparation by an instructor,
The organisation profile or a publisher does not change these identity rules. Several translations
into one language are valid separate records. Formats of the same identified
translation/edition remain main file versions on that record.

Catalogue titles/descriptions may still have localizations. Those localizations
do not create a translated document. Existing translated_document file roles
remain legacy evidence to review, not the new document authoring path. Timed
video/audio derivatives remain under their existing media model.

### Directed relationships and provenance

The existing item_relations store gains an additive relation_metadata column.
Typed edges are translation_of, edition_of, revision_of, excerpt_of and
adaptation_of. An edge can identify an accessible Library source, or an external
or unknown source with a citation. Full, partial and unknown source scope are
explicit. A known source_version_id must belong to that source item; it is not
invented for a published translation whose precise source is unknown. Section,
page and existing TOC references can be recorded without manufacturing article
or chapter records.

The translation group is a discovery hint, not evidence of source direction.
No edges are inferred from existing group membership. Source records are not
modified merely because someone is authorized to edit their own translation.
Unreadable sources and private source-version references are not disclosed by
public relationship reads.

Translator credits use canonical contributor identities and roles. Prepared by,
supplied by, authorisation issuer/basis/evidence and review scope are separate.
These provenance fields are public catalogue statements, not confidential notes,
legal certification or an automatic consequence of upload. The ordinary item
publication authority remains authoritative; no separate certification workflow
is implied. A new translation starts as a draft, without an inherited activity
announcement, source ISBN, publisher, parent ownership or translator credits.

### Course use is a placement decision

One course/session/occurrence attachment keeps its primary item and source
version. It may list up to 20 document_options identifying approved alternative
Library items, exact version_ids, preferred_languages, suitability and a scope
note. An option does not change the resource's bibliographic type or ownership.
A primary assigned reading can itself be a translated edition.

The Library establishes bibliographic relationships; the instructor establishes
suitability for the assignment. Group membership never automatically inserts an
alternative into a course. Official/publication provenance never automatically
outranks the editor's choice. Complete matching editions use the editor's
language preference; partial, supplementary or uncertain readings are not
silently treated as complete replacements. Catalogue-only records do not count
as accessible complete-document coverage.

### Resolution and delivery

Free_Library_Document_Resource_Service is the Library-owned descriptor and
permission boundary. It exposes bibliographic title, actual languages, canonical
credits, provenance, exact permitted main document versions and safe actions.
Metadata access and content access remain distinct. Explicit invalid pins fail
closed rather than changing into an unpinned discovery request. An explicitly
unknown language stays unknown; an absent override preserves existing recorded
bibliographic language.

The optional LMS resolver supplies placement approval, exact version pins and
language preferences. Original source-container references are mapped only to
their exact published Library projection. Shared items used in different
placements retain different pins. Reader and Download use the same selected
record/format. The actual reader UI URL is distinct from its JSON API.

An explicit learner document choice is independent of course text, audio and
subtitles. Format selection remains within the chosen edition. Course-specific
labels remain visible; the selected bibliographic title is separately identified.
Edition navigation does not transfer highlights or page positions. External and
catalogue-only records have honest actions, not invented hosted downloads.

### Publication, retention and migration

New or changed alternative selections must validate before candidate publication.
Invalid, revoked or foreign pins block that candidate instead of silently
removing a requested reading. The previous published snapshot remains intact.
An unavailable optional Library service cannot authorize new alternatives;
byte-identical last-good choices may be retained with a deferred-validation
warning, and delivery still requires current access checks.

Working and released/superseded course references protect pinned files through
the existing deletion-inspection boundary. Detaching a placement is not deleting
a Library item. Withdrawal and access revocation are checked at delivery time.

The original attachment pointer is never changed by saving/deleting a translation.
Schema changes run only through controlled lifecycle migrations, never GET.
Bibliographic writes are rejected while relation metadata storage is pending;
success must not mean that scope, citation or version metadata was discarded.
Existing translated-document tracks have a read-only inventory for supervised
review. No blanket legacy conversion, group-derived lineage or production data
migration is performed by this implementation.

## Interfaces and checks

See RESOURCE_TRANSLATION_IMPLEMENTATION_CONTRACT.md for the finite Library
bibliography and descriptor APIs. The host documents its placement persistence
and response fields in RESOURCE_TRANSLATION_BACKEND_CONTRACT.md. MCP exposes the
same services and revision checks; derived_document_operations remains false.

Focused executable checks cover the real Library and host services together,
source preservation, duplicate-language preferences, exact pins across shared
placements, scope, revocation, metadata redaction, source relationships, omitted
PATCH sections, schema failures, reader/download parity, source-prefill hygiene,
editor save ordering, catalogue-only records, and browser selection at desktop
and mobile widths. Deployment and real-database release rehearsal are separate
from locally passing tests and builds.

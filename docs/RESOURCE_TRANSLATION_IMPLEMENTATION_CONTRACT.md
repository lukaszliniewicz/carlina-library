# Resource translation implementation contract

This is the interface specification for the accepted resource translation tranche, not a parallel product plan. Library and LMS implementations on main share it. No translation generation is included.

The tranche and multilingual-delivery refinement were released in September 2026.
The [support matrix](SUPPORT_MATRIX.md) owns qualification limits; current source
and installed evidence remain separate. Earlier implementation/release notes have
been consolidated into maintainer history.

One multilingual file remains one edition/version. Only explicit version
`language_code=mul` expands its declared bibliography language list; missing
declarations stay unknown and monolingual formats do not inherit another file's
language. `reader_url` and `download_url` address the same authorized version;
Download requests attachment delivery with `inline=0`.

## Model

Every independently selectable document translation is a Library item of its ordinary content type. PDF/EPUB copies of the same identified edition are versions/formats. Catalogue label localizations do not identify translated documents. Translator, supplier, preparer, authorisation and review scope remain separate. Bibliographic relationships identify translation_of, edition_of, revision_of, excerpt_of and adaptation_of, with source scope and uncertainty; grouping alone asserts no directional source.

## Library descriptor

`Free_Library_Document_Resource_Service::describe($item_id, $user_id=0, $version_ids=[], $context='view', $share_token='')` returns array or WP_Error. `describe_many(array $requests, $user_id=0, $context='view')` returns results keyed by requested item ID; requests contain item_id and version_ids.

Descriptor fields: item_id, title (bibliographic title), language_codes (stored bibliography codes when the key exists, even `[]`; else the catalogue label language; `[]` unknown), edition_label, contributors [{id,name,role}], provenance (safe public fields), permalink, metadata_only boolean, versions [{id,language_codes,file_type,label,reader_url,download_url,external_url}], related_items (metadata-authorized summaries with item_id, slug, relation, title, translators and edition_label; no recursive graph). Item metadata and file content policies independently enforced. Static entry points (`::describe`, `::describe_many`) so host adapters call without construction; a supplied actor must equal the current policy principal; repeated `describe_many` requests for one item union their pins. Never provider references or credentials. Explicit version pins must be exact integers (max 20; malformed pins rejected, never coerced into discovery) and validate exact item membership, main document role (never video formats), readiness, and access, and must not fall back to other files. Empty IDs discover current ready main document formats for editors; with no content access the descriptor exposes no version IDs, counts, or formats. Reader URLs are catalogue UI reader pages for supported source/format combinations (MIME-normalized); external URL-only versions offer no hosted Reader/Download and expose only safe http(s) links. Download URLs reuse the capability-bearing delivery URL. Catalogue-only/external records can have no hosted files. GET never performs DDL. Policy principal must equal authorized actor.

REST: GET /free-library/v1/items/{id}/document-resource using same descriptor. GET/PATCH /items/{id}/bibliography manages typed relations and resource provenance; writes require expected_revision and own-item authority, no unauthorised source-item updates. Existing item create translation_of must retain the directed assertion. The finalized authoring JSON contract is documented below.

## LMS placement

Preserve existing primary library_item_id and file_version_id. `document_options` contains approved alternatives: {library_item_id:int, version_ids:int[], preferred_languages:string[], label:string, suitability:'complete'|'assignment_subset'|'supplementary'|'unknown', scope_note:string}. Maximum 20 options. Pins sorted unique. Primary remains a learner choice. Languages come from Library, not course target-language registry. New hosted alternatives require explicit version pins; catalogue-only/external choices are deliberate. Null/empty options preserves legacy primary behavior.

Persist through course/session/occurrence create/edit/reorder/PATCH and publication snapshots. Bibliographic relation alone never adds a course alternative or grants access. Course publication validates and pins approved Library version IDs. Newly added siblings never auto-enter published courses. Withdrawal/access revocation overrides snapshots.

One host resolver generates learner `document_choices`, each descriptor annotated preferred_languages/label/suitability/scope_note; selected_document_item_id, document_requested_language, document_resolved_languages, document_fallback_used, document_selection_reason. Reader and Download consume same chosen descriptor. `resource_item_id` download query only selects approved primary/alternative; no arbitrary version override. Explicit learner choice independent of labels/audio/subtitles. Existing source pointer unchanged by translation save/delete. If Library descriptor unavailable, new alternatives fail closed and existing primary safe behavior remains.

## Library bibliography JSON contract (FINAL)

The bibliography PATCH schema is small and exact. Its writes require a positive
expected revision, replace only supplied sections, and mutate only the owned item.
The older complete item form's `translation_of` path appends/reuses a directed
edge and copies or retains a discovery group in a finite transaction/savepoint.
It rechecks source metadata access without requiring source edit authority. It
never writes the source, never unlinks an edge through omission/zero, and does
not make the full form atomic. Earlier metadata/media effects and that form's
existing revision behavior remain separate from the PATCH command. Clients align to these shapes verbatim.

### GET /free-library/v1/items/{id}/bibliography

Returns `200`:

```json
{
    "item_id": 42,
    "expected_revision": 7,
    "language_codes": ["en"],
    "relations": [
        {
            "relation_type": "translation_of",
            "source_item_id": 11,
            "source_version_id": 0,
            "source_citation": "",
            "source_scope": "full",
            "scope_note": "",
            "toc_citation": ""
        }
    ],
    "provenance": {
        "prepared_by": "A. Editor",
        "supplied_by": "National Library deposit",
        "authorisation": {
            "basis": "licence",
            "issuer": "Rights holder",
            "evidence": "Licence ref 123"
        },
        "review_scope": "full text checked against source"
    },
    "translation_group_id": "uuid-or-empty"
}
```

`relation_type` is one of `translation_of`, `edition_of`, `revision_of`, `excerpt_of`, `adaptation_of`. `source_item_id` is `0` when the source is unknown or external; then `source_citation` (max 500 chars) is required. `source_version_id` (optional, default `0`) pins a known in-house source edition/file and must belong to `source_item_id`; it must be `0` for unknown or external sources and is never inferred for external published translations. A provider hash is never used as a content digest. `language_codes` (optional, max 20 BCP 47 tags) records the actual multilingual document content; `[]` is explicit unknown. The document-resource descriptor prefers this field over guessing from course or label language. `source_scope` is one of `full`, `partial`, `unknown`. `scope_note` (max 1000 chars) and `toc_citation` (max 500 chars) carry the human scope note and table-of-contents citation. `translation_group_id` is discovery only and never asserts a directional source.

### PATCH /free-library/v1/items/{id}/bibliography

Request body (JSON object, `expected_revision` required, positive integer):

```json
{
    "expected_revision": 7,
    "language_codes": ["en", "fr"],
    "relations": [
        {
            "relation_type": "translation_of",
            "source_item_id": 11,
            "source_version_id": 5,
            "source_citation": "",
            "source_scope": "full",
            "scope_note": "",
            "toc_citation": ""
        }
    ],
    "provenance": {
        "prepared_by": "A. Editor",
        "supplied_by": "",
        "authorisation": { "basis": "", "issuer": "", "evidence": "" },
        "review_scope": ""
    }
}
```

Rules: at most 50 relations; `(relation_type, source_item_id, source_version_id, source_citation)` tuples must be unique within the request. Only the documented keys are accepted; `expected_revision` must be a native integer and the actor must match the current user. Writes require the migrated `relation_metadata` column and fail with a schema-pending error otherwise (never lossy); reads degrade conservatively. An omitted `relations` array preserves the stored edges (provenance- or language-only PATCH); an explicit array replaces them, and an explicit `[]` clears only the typed edges, never `reference` edges. A revision-only body returns the current bibliography without a write. A relation with `source_item_id > 0` requires the source item to exist with readable metadata (edit rights on the source are NOT required); the source record is never modified. A positive `source_version_id` must belong to `source_item_id` (checked against the version's owning item, never against a provider hash). `source_item_id` equal to the owned item, or any same-type directed cycle back to the owned item (two-node or multi-hop), is rejected with `409`. Unknown-source relations (`source_item_id: 0`) require a non-empty `source_citation` and must keep `source_version_id: 0`. Public GET requires readable own-item metadata and filters edges through source policy: unreadable sources are dropped and pins are shown only with source content access. An omitted `provenance` object preserves the stored provenance; an explicit object replaces it wholesale. An omitted `language_codes` array preserves the stored codes; an explicit array (including `[]` for explicit unknown) replaces them. Full item saves preserve the stored bibliography provenance/language keys against stale editor blobs. Translator credits always use the existing canonical contributor (author) relations, never this endpoint. A successful mutating save bumps the owned item `content_revision` by exactly one and returns the GET shape with the new `expected_revision`.

## MCP boundary

MCP exposes exactly the REST shapes above and nothing else: `library_get` with `bibliography` or `document_resource` reads the GET shapes (compact defaults project the same fields after REST authorization and redaction), and `library_update` with `bibliography` routes the PATCH body unchanged with LMS-managed items denied before dispatch. `library_preview` plans the PATCH without dispatching it. The advertised capabilities are `bibliographic_relations` and `document_resource_selection`; `derived_document_operations` remains false because this feature manages bibliographic records only and never generates translations, converts files, or moves bytes. Learner resource choices stay in the existing host MCP course/syllabus payloads.

# Architecture decision records

ADRs record decisions that constrain implementation and compatibility. They do
not replace [`../../ARCHITECTURE.md`](../../ARCHITECTURE.md), which remains the
current system-level view and lists these records by topic, or
[`../../IMPLEMENTATION_PLAN.md`](../../IMPLEMENTATION_PLAN.md), which owns work
status.

The records are history: each keeps a decision as it was made. Write a new one
only when a public contract, the data model or a security boundary changes.

| ADR                                                                                                                                    | Status   | Decision                                                                                                             |
| -------------------------------------------------------------------------------------------------------------------------------------- | -------- | -------------------------------------------------------------------------------------------------------------------- |
| [`0001-additive-installation-context.md`](0001-additive-installation-context.md)                                                       | Accepted | Introduce a read-only, legacy-default installation context before any setup writer                                   |
| [`0002-diagnostic-feature-registry.md`](0002-diagnostic-feature-registry.md)                                                           | Accepted | Observe existing feature state without granting the registry configuration authority                                 |
| [`0003-policy-vocabulary-and-legacy-mapping.md`](0003-policy-vocabulary-and-legacy-mapping.md)                                         | Accepted | Separate principals, owners, creators, workspaces, audiences, credentials, and LMS projections                       |
| [`0004-policy-decision-contract.md`](0004-policy-decision-contract.md)                                                                 | Accepted | Define an inert operation/result vocabulary before moving any authorization path                                     |
| [`0005-configuration-ownership-and-redaction.md`](0005-configuration-ownership-and-redaction.md)                                       | Accepted | Classify configuration ownership and exposure before adding persistence or setup writes                              |
| [`0006-lms-projection-authority-boundary.md`](0006-lms-projection-authority-boundary.md)                                               | Accepted | Keep linked resources local and make LMS-owned projections fail closed through a versioned gateway                   |
| [`0007-source-storage-delivery-boundaries.md`](0007-source-storage-delivery-boundaries.md)                                             | Accepted | Separate externally owned catalogue sources, managed blobs, and policy-gated delivery                                |
| [`0008-capability-vocabulary-before-assignment.md`](0008-capability-vocabulary-before-assignment.md)                                   | Accepted | Define neutral capabilities and role templates without registering or assigning them                                 |
| [`0009-lms-authoring-media-authority-boundary.md`](0009-lms-authoring-media-authority-boundary.md)                                     | Accepted | Separate mutable LMS authoring/media authority from immutable projection delivery                                    |
| [`0010-protected-revisioned-setup-state.md`](0010-protected-revisioned-setup-state.md)                                                 | Accepted | Add an admin-only idempotent setup-state command with database-backed optimistic concurrency                         |
| [`0011-presets-as-explicit-default-intent.md`](0011-presets-as-explicit-default-intent.md)                                             | Accepted | Define presets and exposure as pure preview intent before any settings, role, or page mutation                       |
| [`0012-webdav-source-identity-and-egress-safety.md`](0012-webdav-source-identity-and-egress-safety.md)                                 | Accepted | Bound selectable WebDAV roots, remote identity, capabilities, and outbound network access                            |
| [`0013-journaled-setup-adoption-saga.md`](0013-journaled-setup-adoption-saga.md)                                                       | Accepted | Journal setup adoption as a revisioned preview/apply/verify/rollback saga                                            |
| [`0014-staged-setup-adoption-execution.md`](0014-staged-setup-adoption-execution.md)                                                   | Accepted | Execute each setup-adoption domain through its own confirmation and resumable command                                |
| [`0015-recover-drifted-setup-adoption.md`](0015-recover-drifted-setup-adoption.md)                                                     | Accepted | Archive only a demonstrably drifted active adoption so a fresh preview can be created                                |
| [`0016-resume-interrupted-setup-adoption-visibility.md`](0016-resume-interrupted-setup-adoption-visibility.md)                         | Accepted | Resume only the exact visibility action whose one-time confirmation was durably consumed                             |
| [`0017-separately-confirmed-catalogue-page-adoption.md`](0017-separately-confirmed-catalogue-page-adoption.md)                         | Accepted | Prepare, apply, resume, and safely roll back catalogue-page adoption inside the existing saga                        |
| [`0018-minimal-fresh-install-activation-lifecycle.md`](0018-minimal-fresh-install-activation-lifecycle.md)                             | Accepted | Suppress legacy page creation only for unequivocally new marker-backed installations                                 |
| [`0019-standalone-deployment-and-shell-theme.md`](0019-standalone-deployment-and-shell-theme.md)                                       | Accepted | Separate standalone deployment from product presets and bound the container-only shell theme                         |
| [`0020-separately-confirmed-role-capability-adoption.md`](0020-separately-confirmed-role-capability-adoption.md)                       | Accepted | Add role capabilities through an explicit version-three setup-adoption stage                                         |
| [`0021-explicit-public-catalogue-presentation.md`](0021-explicit-public-catalogue-presentation.md)                                     | Accepted | Keep private installation identity separate from explicit revisioned public catalogue copy                           |
| [`0022-operational-bootstrap-and-behavioural-default-ownership.md`](0022-operational-bootstrap-and-behavioural-default-ownership.md)   | Accepted | Keep operational bootstrap automatic, leave fresh disabled flags absent, and preserve administrator-owned type rows  |
| [`0023-explicit-setup-adoption-finalization.md`](0023-explicit-setup-adoption-finalization.md)                                         | Accepted | Explicitly close only a server-proven verified or fully compensated setup adoption                                   |
| [`0024-classified-public-documentation-projection.md`](0024-classified-public-documentation-projection.md)                             | Accepted | Classify every public documentation surface; the source projection is retired                                        |
| [`0025-passive-source-blob-delivery-job-contracts.md`](0025-passive-source-blob-delivery-job-contracts.md)                             | Superseded in part by ADR-0196 | Define inert source, managed-blob, policy-gated delivery, and durable-job contracts before persistence               |
| [`0026-explicit-source-boundary-persistence.md`](0026-explicit-source-boundary-persistence.md)                                         | Accepted | Create the four source-boundary stores only through explicit, confirmed, postcondition-verified maintenance          |
| [`0027-protected-source-registry-secrets-and-asset-bindings.md`](0027-protected-source-registry-secrets-and-asset-bindings.md)         | Superseded in part by ADR-0196 | Add typed private source configuration, externally keyed secret envelopes, and server-owned catalogue-asset bindings |
| [`0028-bounded-durable-job-attempts-and-source-ownership.md`](0028-bounded-durable-job-attempts-and-source-ownership.md)               | Accepted | Put bounded attempts and exact per-kind source ownership into the durable command identity                           |
| [`0029-executable-durable-job-lease-and-transition-contract.md`](0029-executable-durable-job-lease-and-transition-contract.md)         | Accepted | Make claim credentials, checkpoints, server time, bounds, transitions, and concurrency executable before first write |
| [`0030-separate-durable-job-inspection-from-execution-readiness.md`](0030-separate-durable-job-inspection-from-execution-readiness.md) | Accepted | Keep drifted jobs inspectable while claim alone grants current-generation execution authority                        |
| [`0031-allowlisted-local-mount-source-boundary.md`](0031-allowlisted-local-mount-source-boundary.md)                                   | Accepted | Bind local catalogue sources to deployment aliases with strict read-only canonical-path containment                  |
| [`0032-local-private-managed-blobs-and-detached-delivery.md`](0032-local-private-managed-blobs-and-detached-delivery.md)               | Superseded by ADR-0196 | Own private local blobs through observable pending state and detached policy-bound application streaming             |
| [`0033-protected-resumable-source-scan-state.md`](0033-protected-resumable-source-scan-state.md)                                       | Accepted | Persist protected scan sessions and exact observation membership outside job checkpoints and catalogue ownership     |
| [`0034-detached-source-scan-session-and-observation-store.md`](0034-detached-source-scan-session-and-observation-store.md)             | Accepted | Atomically checkpoint valid observations and private cursors without transport, enumeration, or import authority     |
| [`0035-non-reversible-source-scan-findings.md`](0035-non-reversible-source-scan-findings.md)                                           | Accepted | Extend scan membership with non-reversible observation/finding identity through a resumable schema-v4 migration      |
| [`0036-detached-bounded-local-mount-enumeration.md`](0036-detached-bounded-local-mount-enumeration.md)                                 | Accepted | Commit mixed discovery pages and traverse allowlisted local mounts through deterministic bounded private cursors     |
| [`0037-private-ordered-scan-spools.md`](0037-private-ordered-scan-spools.md)                                                           | Superseded in part by ADR-0196 | Add an explicit private ordered-spool capability for bounded scalable flat-directory traversal                       |
| [`0038-detached-linux-sqlite-spool-producer.md`](0038-detached-linux-sqlite-spool-producer.md)                                         | Superseded by ADR-0196 | Feed private ordered spools through a capability-gated GNU-find/SQLite producer                                      |
| [`0039-private-sqlite-producer-execution.md`](0039-private-sqlite-producer-execution.md)                                               | Superseded by ADR-0196 | Make the Linux spool producer's local SQLite, process, and replay boundaries exact                                   |
| [`0040-detached-ready-spool-enumeration.md`](0040-detached-ready-spool-enumeration.md)                                                 | Superseded by ADR-0196 | Atomically bind and consume one ready local-mount spool through a private cursor-v3 scan                             |
| [`0041-protected-source-analysis-evidence.md`](0041-protected-source-analysis-evidence.md)                                             | Superseded in part by ADR-0196 | Persist immutable versioned source-analysis and same-scan duplicate evidence outside discovery and catalogue state   |
| [`0042-detached-source-analysis-evidence-store.md`](0042-detached-source-analysis-evidence-store.md)                                   | Superseded by ADR-0196 | Record immutable scan analysis and bounded private duplicate evidence through a detached exact-replay store          |
| [`0043-detached-bounded-local-source-analysis.md`](0043-detached-bounded-local-source-analysis.md)                                     | Superseded by ADR-0196 | Analyze one completed local observation through bounded stable reads and an optional blinded content fingerprint     |
| [`0044-path-free-reviewed-source-import-intent.md`](0044-path-free-reviewed-source-import-intent.md)                                   | Superseded by ADR-0196 | Canonicalize bounded path-free reviewed import intent without granting catalogue or storage write authority          |
| [`0045-protected-reviewed-import-journal-schema.md`](0045-protected-reviewed-import-journal-schema.md)                                 | Accepted | Append exact reviewed-import journal tables through the explicit restart-safe source-schema migration                |
| [`0046-protected-reviewed-import-journal.md`](0046-protected-reviewed-import-journal.md)                                               | Superseded by ADR-0196 | Persist reviewed-import intent as an immutable bounded server-reproved snapshot without import authority             |
| [`0047-staged-reviewed-import-application.md`](0047-staged-reviewed-import-application.md)                                             | Superseded by ADR-0196 | Apply one reviewed entry to an existing version through a durable copy-before-binding staged operation               |
| [`0048-externally-retained-direct-source-bindings.md`](0048-externally-retained-direct-source-bindings.md)                             | Superseded by ADR-0196 | Pin reviewed observation and operator-retention evidence before direct source delivery                               |
| [`0049-known-managed-import-reconciliation.md`](0049-known-managed-import-reconciliation.md)                                           | Superseded by ADR-0196 | Retain one application-keyed managed-blob recovery fact without binding or deleting anything                         |
| [`0050-explicit-source-loss-retention-policy.md`](0050-explicit-source-loss-retention-policy.md)                                       | Accepted | Separate trusted source-loss facts, non-destructive retention review, and supervised execution                       |
| [`0051-protected-source-retention-journal-schema.md`](0051-protected-source-retention-journal-schema.md)                               | Accepted | Append separate source-binding case, trusted evidence, and immutable review relations in source schema v10           |
| [`0052-trusted-source-retention-fact-journal.md`](0052-trusted-source-retention-fact-journal.md)                                       | Superseded by ADR-0196 | Derive database and detached local-source facts before immutable retention evidence persistence                      |
| [`0053-separately-confirmed-source-binding-quarantine.md`](0053-separately-confirmed-source-binding-quarantine.md)                     | Superseded by ADR-0196 | Reprove reviewed facts, policy, and confirmation before one atomic reversible direct-binding quarantine              |
| [`0054-managed-blob-cleanup-request-journal.md`](0054-managed-blob-cleanup-request-journal.md)                                         | Superseded by ADR-0196 | Append an actor-bound managed-blob cleanup request only after an exact fail-closed v11 reference audit               |
| [`0055-transport-free-durable-job-execution-step.md`](0055-transport-free-durable-job-execution-step.md)                               | Accepted | Map one authenticated claimed job and exact handler instruction to an existing lease-guarded store transition        |
| [`0056-supervised-php-child-protocol.md`](0056-supervised-php-child-protocol.md)                                                       | Superseded by ADR-0196 | Bound source-byte handler work to one canonical direct-child PHP protocol with a kill/reap deadline                  |
| [`0057-application-keyed-managed-copy-job.md`](0057-application-keyed-managed-copy-job.md)                                             | Superseded by ADR-0196 | Key managed-copy `blob_import` v2 jobs by reviewed application authority before supervised execution                 |
| [`0058-fixed-managed-copy-child-bootstrap.md`](0058-fixed-managed-copy-child-bootstrap.md)                                             | Superseded by ADR-0196 | Compose managed copy only inside one fixed supervised child with server-only deployment paths                        |
| [`0059-version-owned-document-tables-of-contents.md`](0059-version-owned-document-tables-of-contents.md)                               | Accepted | Keep PDF and EPUB navigation version-owned, reviewable, source-bound, and separately publishable                     |

Accepted ADRs are not silently rewritten. Supersede one with a new ADR when the
decision changes.

- [ADR-0060: Recommendation provenance and editorial presentation](0060-editorial-recommendation-provenance.md).
- [ADR-0061: Bounded editorial commands and LMS author identity](0061-bounded-editorial-commands-and-author-identity.md).
- [ADR-0062: Drive-backed LMS subtitle upload and storage](0062-drive-backed-lms-subtitle-storage.md).

- [ADR-0063: Document translation records and course choices](0063-document-translation-records-and-course-choices.md): distinct document records, directed sources, public provenance, and approved pinned LMS alternatives.

- [ADR-0064: Frontend Library administration](0064-frontend-library-administration.md): existing settings and setup in frontend management with protected, redacted commands and compatibility redirects.

- [ADR-0065: Scoped catalogue filter availability](0065-scoped-catalogue-facets.md): shared policy-filtered discovery queries, disjunctive facets, unavailable failures and removable selections.

- [ADR-0066: Multipart books and explicit published parts](0066-multipart-books-and-published-parts.md): optional version-owned part markers, ordered child records, and MCP cataloguing guidance.

- [ADR-0067: Version-preserving item file commands](0067-version-preserving-item-file-commands.md): bounded rename/replacement/rollback, retained file identity, navigation and explicit MCP writes.

- [ADR-0068: Drive-first LMS publication with deferred post-publication YouTube captions](0068-drive-first-deferred-captions.md): read-only same-language native gate with physical VTT proof, deferred sync contract, per-method transaction ownership, fail-closed leases, and end-to-end provider retry data.

- [ADR-0069: Reader loading and compatibility transport](0069-reader-loading-and-compatibility-transport.md): independent engine loading, bounded preparation/search, resilient progress, and authorized existing-reader range delivery.

- [ADR-0070: Recoverable attached-file trash](0070-recoverable-attached-file-trash.md): explicit trash/restore, 30-day replacement retention, EPUB replacement and guarded expired-file purge.

- [ADR-0071: Resource languages and catalogue text translations](0071-resource-language-and-catalogue-text.md): actual-language discovery, metadata fallback and a separate advanced catalogue-text editor.

- [ADR-0072: Bounded search and transient reader matches](0072-bounded-search-and-transient-reader-matches.md): neutral term parsing, lean policy-scoped discovery, metadata-only child outlines and exact transient EPUB/PDF match navigation.

- [ADR-0073: Maintenance first and finite legacy retirement](0073-maintenance-first-and-finite-legacy-retirement.md): complete current repairs, normalization and verified asset conversion before feature expansion; retire duplicate implementations after a finite proven cutover.

- [ADR-0074: Verified ineligible item activity removal](0074-verified-ineligible-item-activity-removal.md): checked current absence, finite optional-host failure and explicit partial-save reporting.

- [ADR-0075: Required media persistence and subtitle wrapper retirement](0075-required-media-persistence-and-subtitle-wrapper-retirement.md): checked required reads/writes/readbacks, explicit partial-save failures and removal of the unused error-discarding wrapper.
- [ADR-0076: Verified YouTube projection and deletion ownership](0076-verified-youtube-projection-and-deletion-ownership.md): checked current compatibility projection/detachment and refusal to take a caller transaction during owned media deletion.

- [ADR-0077: Required YouTube reconciliation proof](0077-required-youtube-reconciliation-proof.md): exact legacy identity, conflict/projection census, proven required writes, owned transactions and readiness promotion before installation cutover.

- [ADR-0078: Selected read-only YouTube conversion plans](0078-selected-youtube-conversion-plan.md): bounded current snapshots, explicit authority, private installation-bound manifests and observed drift refusal before selected apply.

- [ADR-0079: Coherent Library import media and selected fact admission](0079-coherent-library-import-media-and-selected-fact-admission.md): one-row primary/caption projections, deterministic selection, a finite bare-YouTube compatibility read and locked consumed-fact comparison.

- [ADR-0080: Current import selection admission point](0080-current-import-selection-admission-point.md): checked current candidate choices, retained exact pins and an explicit later-editorial-edit boundary.

- [ADR-0081: Current import root type admission](0081-current-import-root-type-admission.md): shared current category identity/membership proof before LMS writes, compatible deletion order and concurrent independent imports.

- [ADR-0082: Initial import copied-credit admission](0082-initial-import-copied-credit-admission.md): current ordered credit comparison, retained known identities, distinct root/child transforms and explicit pending concurrency/profile/helper proof.

- [ADR-0083: Current contributor classification admission](0083-current-contributor-classification-admission.md): current raw classification facts, coordinated borrowed caller order and required roster consumption without a second policy or reusable grant.

- [ADR-0084: Current contributor profile inputs](0084-current-contributor-profile-inputs.md): complete locked canonical formatter inputs, required-map validation and preserved classification/provider boundaries.

- [ADR-0085: Current syllabus attachment reference admission](0085-current-syllabus-attachment-reference-admission.md): retained canonical item/version existence and option membership before draft attachment persistence, preserving legacy pin and omission/clear behavior.

- [ADR-0086: Existing managed image path admission](0086-existing-managed-image-path-admission.md): preserve unchanged local cover/photo paths while requiring supported staging or attachment workflows for new paths; copied-cover compensation and legacy shared references remain separate.

- [ADR-0087: Failed attachment-cover copy compensation](0087-failed-attachment-cover-copy-compensation.md): current reference and held-file proof after known owned failure, with ambiguous outcomes retained and duplicate transaction logic retired.

- [ADR-0088: Required parent-date completion](0088-required-parent-date-completion.md): distinct checked sorting/range effects, course-only legacy end-date encoding and explicit partial-save failure.

- [ADR-0089: Required hierarchy and reference completion](0089-required-hierarchy-and-reference-completion.md): checked inheritance/detach outcomes, family-scoped reference replacement and preserved passive LMS link presentation.

- [ADR-0090: Shared canonical subtitle completion](0090-shared-canonical-subtitle-completion.md): exact keeper/retirement proof across current callers, owned REST metadata transaction and retained bytes on uncertain completion.

- [ADR-0091: Verified deleted-item activity completion](0091-verified-deleted-item-activity-completion.md): shared absence proof, root/child cache invalidation and explicit committed partial completion without skipped follow-ups.

- [ADR-0092: Shared comment activity completion](0092-shared-comment-activity-completion.md): distinct item/comment identities, one passive absence proof and explicit committed failures without skipped descendants.

- [ADR-0093: Owned comment mutations](0093-owned-comment-mutations.md): checked owned transactions, item-first coordination, exact subtree writes and retained item-deletion comment semantics.

- [ADR-0094: Owned staged-cover completion](0094-owned-staged-cover-completion.md): centralized checked transaction closure, held-copy compensation after verified rollback and retained ambiguous outcomes.

- [ADR-0095: Writer post-persistence follow-ups](0095-writer-post-persistence-followups.md): contained optional callbacks, continued independent attempts and finite required cache/activity outcomes after persisted mutations.

- [ADR-0096: Checked media deletion and independent finalizers](0096-checked-media-deletion-finalizers.md): verified owned completion, retained ambiguous commits and continued independent media/cover follow-ups.

- [ADR-0097: Required reconciliation version persistence](0097-required-reconciliation-version-persistence.md): checked canonical/version writes and legacy insertion with exact current owner/field proof before counting or retirement.

- [ADR-0098: Detached reconciliation effects](0098-detached-reconciliation-effects.md): idle item-locked preparation, exact snapshot/configuration reproof, explicit transaction completion and retained partial outcomes.

- [ADR-0099: Atomic selected YouTube conversion receipts](0099-atomic-selected-youtube-conversion-receipts.md): private insert-once replay receipt in the catalogue transaction; restoration and transport remain gated.

- [ADR-0100: Exact YouTube conversion restoration](0100-exact-youtube-conversion-restoration.md): monotonic inverse revisions and a separate immutable replay receipt; operational conversion remains gated.

- [ADR-0101: Current projection staging reference admission](0101-current-projection-staging-reference-admission.md): retained current references in borrowed or short owned SQL; public validation remains lock-free.

- [ADR-0102: Atomic owned-projection withdrawal](0102-atomic-owned-projection-withdrawal.md): checked host-owned course/root visibility changes without ordinary REST edits or compensation.
- [ADR-0103: Canonical-only initial Library import media](0103-canonical-only-initial-library-import-media.md): supersedes the bare-YouTube import exception, normalizes nested editable aliases and retains current canonical selection admission.
- [ADR-0104: Explicit canonical child media deletion](0104-explicit-canonical-child-media-deletion.md): preserves canonical upsert arrays, forwards explicit deletion IDs and confines inferred cleanup to the retained flat compatibility branch.
- [ADR-0105: Ordinary canonical media input](0105-ordinary-canonical-media-input.md): rejects active YouTube aliases before ordinary writes, removes inferred alias detachment and retains canonical projection and owner-specific deletion.
- [ADR-0106: Selected YouTube upgrade workflow](0106-selected-youtube-upgrade-workflow.md): retires global YouTube write passes, registers explicit reviewed apply/inverse and preserves other normalization and owner-specific readiness gates.
- [ADR-0107: Selected YouTube alias retirement](0107-selected-youtube-alias-retirement.md): new plans preserve canonical identities and clear the mirror; committed v1 receipts retain exact replay and restoration.
- [ADR-0108: Canonical media mirror writer retirement](0108-canonical-media-mirror-writer-retirement.md): ordinary saves and owned publication admit existing identities before clearing aliases and preserve canonical triggers, caller ownership and recovery.
- [ADR-0109: host-owned accounted YouTube alias retirement](0109-network-owned-accounted-youtube-alias-retirement.md): a fixed owner-maintenance family clears redundant aliases without changing canonical media, item revisions or publications; private-plan recovery remains explicit.
- [ADR-0110: Finite legacy LMS owner maintenance witnesses](0110-finite-legacy-lms-owner-maintenance-witnesses.md): explicit transitional root and media-container witnesses extend only the fixed maintenance families; canonical root/child conversion remains a separate gate.
- [ADR-0111: Current gateway authorities only](0111-current-gateway-authorities-only.md): retires absence-only legacy authorizers while preserving exact current gateway decisions and standalone reference-absence proof.

- [ADR-0112: Canonical attachment translation fingerprints](0112-canonical-attachment-translation-fingerprints.md): shares delivery selection, ignores redundant flat mirrors and preserves explicit re-review and immutable publication history.
- [ADR-0113: Ordinary item translation input retirement](0113-ordinary-item-translation-input-retirement.md): canonical caption/transcript writers replace input aliases; existing response projections and separate asset/reference gates remain.
- [ADR-0114: Canonical-only attachment consumers](0114-canonical-only-attachment-consumers.md): retires flat delivery, primary selection and fileless fingerprint fallbacks while preserving curated alternatives, explicit re-review and immutable history.
- [ADR-0115: Canonical syllabus primary imports](0115-canonical-syllabus-primary-imports.md): retains truthful primary roles, current consumed facts and enabled language locks while writing canonical media and draft targets in the owning import transaction.
- [ADR-0116: Canonical course media delivery](0116-canonical-course-media-delivery.md): retires flat playback, caption and syllabus-download fallbacks; public media and coverage use immutable snapshot inputs under existing content authority.
- [ADR-0117: Gateway-owned exact-version delivery](0117-gateway-owned-version-delivery.md): keeps published and explicit draft-preview media authority in their gateways, with exact Library readiness and no preview fallback.
- [ADR-0118: Canonical current media and reference retirement](0118-canonical-current-media-and-reference-retirement.md): persists canonical imported captions, removes flat fields from new publication copies and current reference reads, and retains historical deletion guards and conversion gates.
- [ADR-0119: Explicit current projection identities](0119-explicit-current-projection-identities.md): retires inferred current ownership and ordinary shared-root conversion after verified cutover, while preserving finite maintenance recovery and immutable history.
- [ADR-0120: Canonical translation storage retirement](0120-canonical-translation-storage-retirement.md): converts duplicate translation rows to reviewed canonical aliases and private recovery receipts, preserves original-source references, and retires ordinary relational storage.
- [ADR-0121: Canonical file-command media authority](0121-canonical-file-command-media-authority.md): retires root-source inference and mirror writes, preserves canonical recovery and stages reviewed subtitle bytes with untouched original provenance.
- [ADR-0122: Item-root media storage retirement](0122-item-root-media-storage-retirement.md): omits physical roots from ordinary writes and fresh schema, preserves canonical provenance, and bounds reviewed conversion, contraction and recovery.
- [ADR-0123: Explicit canonical end-date metadata](0123-explicit-canonical-end-date.md): admits the existing nullable endpoint through canonical commands and forms before the separate course overload conversion.
- [ADR-0124: Canonical course dates and publishers](0124-canonical-course-dates-and-publishers.md): retires implicit parent ranges and ordinary aliases, preserves explicit precision and separates host schedule authority from Library metadata.
- [ADR-0125: Canonical contributor photo inputs](0125-canonical-contributor-photo-inputs.md): retires required stored image IDs from current contributor profiles and ordinary author-photo writes, while preserving exact canonical persistence and finite conversion/reference gates.
- [ADR-0126: Primary image storage retirement](0126-primary-image-storage-retirement.md): omits six stored image markers from fresh schemas, preserves additive upgrades and canonical references, and bounds private contraction with sealed-window and backup recovery proof.
- [ADR-0127: Bibliographic storage retirement](0127-bibliographic-storage-retirement.md): omits ten rejected metadata aliases from fresh schemas, preserves canonical claims and additive upgrades, and requires reviewed private preimages before explicit contraction.

- [ADR-0128: Canonical item language and storage retirement](0128-canonical-item-language-storage.md): canonical-only ordinary language projections, checked historical-column admission and finite archival contraction with inherited version languages preserved.
- [ADR-0129: Optional historical YouTube alias storage](0129-optional-historical-youtube-storage.md): proved optional storage for current writers and reconciliation, unchanged finite historical recovery, and backed-up single-column contraction.

- [ADR-0130: Canonical-only ordinary item media input](0130-canonical-only-item-media-input.md): retires flat child reconstruction and inferred deletion after editor conversion, retaining canonical upserts, explicit lifecycle deletion and read-only primary projections.
- [ADR-0131: Canonical media-version language and role inputs](0131-canonical-version-metadata-input.md): retires ordinary version-language keys and role aliases after a finite census, with shared admission, inherited NULLs and current reference authority preserved.
- [ADR-0132: Explicit bookmark state and checked metadata ownership](0132-explicit-bookmark-state.md): retires toggling after caller conversion, shares checked user-row ownership with privacy erasure, and preserves explicit uncertainty and profile privacy.
- [ADR-0133: Session-bound bookmark writes](0133-bookmark-session-bound-writes.md): supersedes only the metadata API writer requirement with private-key prepared DML fenced inside each statement, preserving explicit uncertainty after connection loss.

- [ADR-0134: Explicit direct collection membership](0134-explicit-collection-membership.md): replaces filtered full-set writes with bounded intents, preserves collection authority, coordinates first-party membership writers, and records remaining lifecycle limits.
- [ADR-0135: Explicit collection unsharing](0135-explicit-collection-unsharing.md): retires implicit bulk revocation after malformed recipient conversion, preserving named query requests and existing sharing authority.
- [ADR-0136: Checked collection sharing](0136-checked-collection-sharing.md): owns bounded invitation/link intent, session-bound persistence, exact postimages and acknowledged refresh while retaining separate lifecycle limits.
- [ADR-0137: Checked individual collection deletion](0137-checked-individual-collection-deletion.md): owns childless deletion, scoped cleanup and checked completion with exact client acknowledgement; group-root enrollment remains separate.
- [ADR-0138: Checked group collection enrollment](0138-checked-group-collection-enrollment.md): coordinates positive group assignment with actual BuddyPress deletion and refuses host creation after an unproved lookup.
- [ADR-0139: Optional Poppler PDF previews](0139-optional-poppler-pdf-previews.md): admits bounded native PDF rendering with conservative geometry checks and existing Imagick fallback.
- [ADR-0140: Explicit item invitation removal](0140-explicit-item-invitation-removal.md): retires implicit bulk removal, shares the pure item/collection intent parser and preserves separate persistence guarantees.
- [ADR-0141: Isolate item secret-link writes from metadata](0141-item-secret-link-write-isolation.md): retires raw form tokens and stale metadata replay, preserves explicit server hardening, and replaces private-import clearing with no-link creation.
- [ADR-0142: One checked sharing owner for items and collections](0142-finite-checked-sharing-owner.md): retires collection-only copies and inline item writes while preserving separate policy and token semantics under one session-bound protocol.
- [ADR-0143: Course resource documents and version-specific reading starts](0143-course-resource-document-contracts.md): keeps course placement and access in host, canonical uploads/navigation/delivery in Library, with private working previews and exact publication mappings.
- [ADR-0144: Confirmed comment save response completion](0144-confirmed-comment-save-completion.md): carries verified save identity through failed response hydration, prevents blind form repeats and contains optional post-persistence event exceptions.

- [ADR-0145: Member-only Library references in course resources](0145-member-library-resource-references.md): actor-sensitive admission and viewer access for independent references, preserving strict public index behavior.
- [ADR-0146: Explicit course copies of personal private documents](0146-private-library-course-copies.md): owner-authorized course staging, independent navigation and course-inherited delivery while preserving the original private work.

- [ADR-0147: Current-authority media credentials](0147-current-authority-media-credentials.md): signed provenance selects fresh account or link policy; native acknowledged reads replace retained-result authority.

- [ADR-0148: Named-share notification ownership](0148-named-share-notifications.md): grant-bound outbox events, current recipient policy, optional-host adapters and host-owned delivery channels.

- [ADR-0149: Google authorization publication ownership](0149-google-authorization-publication.md): shared original-session settings ownership, fresh SDK publication proof and access-only service clients.

- [ADR-0150: Optional OAuth MCP delegation](0150-optional-oauth-mcp-delegation.md): separate provider ownership, native per-operation authority, revocable derived file credentials and app-controlled bounded uploads.

- [ADR-0151: Private PDF staging privacy](0151-private-pdf-staging-privacy.md): opaque parentless provider stages with owner-only permission proof before upload issuance and replay.

- [ADR-0152: OAuth delivery for exact working course versions](0152-oauth-working-course-media.md): separate course/version capabilities for unattached working media with current native and credential reproof.

- [ADR-0153: Registered OAuth delegation sources](0153-registered-oauth-delegation-sources.md): bounded server-side scope aliases preserve original resource and credential binding across composed native services.

- [ADR-0154: Composed course upload continuation](0154-composed-course-upload-continuation.md): caller-owned upload wrapping and native continuation authority preserve frozen claims across legitimate course revision advances.

- [ADR-0155: Library-local e-ink display](0155-library-local-eink-display.md): one consent-aware installation-scoped display owner, explicit presentation adapters and a bounded next-tranche exception to maintenance sequencing.

- [ADR-0156: React-first public rendering](0156-react-first-public-rendering.md): retires duplicate PHP interfaces, preserves server metadata and initial JSON, and confines basic public browsing to noscript.

- [ADR-0157: Primary deferred captions and upload attestation](0157-primary-deferred-captions-and-upload-attestation.md): frozen per-publication pair policy and bounded non-managed owner metadata preserve native delivery and existing snapshots.

- [ADR-0158: Revisioned quick-filter settings](0158-revisioned-quick-filter-settings.md): public read admission, catalogue-editor revision checks, verified option/cache completion and retirement of unchecked legacy saves.

- [ADR-0159: Locked author primary updates and structured names](0159-locked-author-primary-updates.md): current row locks, component-derived names and checked primary completion preserve caller ownership and separate follow-ups.

- [ADR-0160: Owned category parent mutations](0160-owned-category-parent-mutations.md): locked current ancestry and original-session completion reject invalid reparents while preserving orphan boundaries and sequential bulk effects.

- [ADR-0161: Subtitle reference track admission](0161-subtitle-reference-track-admission.md): current absence proofs refuse occupied tracks while preserving exact versions, caller transactions and original lock ownership.

- [ADR-0162: Reference-safe canonical subtitle retirement](0162-reference-safe-canonical-subtitle-retirement.md): short owned or borrowed retirement scopes preserve LMS-managed captions and exact working/published pins.

- [ADR-0163: Finite legacy-cipher storage rebinding](0163-finite-legacy-cipher-storage-rebinding.md): byte-proved private document copies preserve canonical identities, current TOCs, stale-state boundaries and recovery before ordinary CBC retirement.

- [ADR-0164: Prepared source-subtitle revisions](0164-prepared-source-subtitle-revisions.md): current host source authority creates a staged successor while preserving immutable predecessors, exact receipts and checked Library completion.

- [ADR-0165: Authenticated content and historical cipher recovery](0165-authenticated-content-and-historical-cipher-recovery.md): ordinary FLG1-only delivery and explicit encrypted historical quarantine preserve conversion and canonical recovery boundaries.

- [ADR-0166: Complete or refused item projections](0166-complete-or-refused-item-projections.md): operation-local traversal and serialized-data limits refuse incomplete full/edit responses while bounded outline continuation remains a separate maintenance requirement.

- [ADR-0167: Metadata availability and public concealment](0167-metadata-availability-and-public-concealment.md): normalized gateway unavailability refuses incomplete metadata reads while anonymous direct owned/ambiguous roots retain missing-item concealment.

- [ADR-0168: Explicit hierarchy-free item reads](0168-explicit-hierarchy-free-item-reads.md): root/card callers may omit unused hierarchy with an explicit marker while full/edit defaults and bounded outline requirements remain.

- [ADR-0169: Bounded current-state item outlines](0169-bounded-current-state-item-outlines.md): finite direct-child pages, context-bound opaque continuation and separate paged detail admission preserve current authority without claiming a complete tree or snapshot.

- [ADR-0170: Language-prefixed public item equivalents](0170-language-prefixed-public-item-equivalents.md): published catalogue-text translations gain prefixed item URLs, localized SEO and language lists while the bare item URL remains canonical and missing equivalents remain 404.

- [ADR-0171: Language-prefixed catalogue listing](0171-language-prefixed-catalogue-listing.md): the catalogue is served under every launched prefix with translated list reads; only listings with an item equivalent are indexed, alternated and listed in the sitemap, and other prefixed Library paths redirect to their bare paths.
- [ADR-0172: Prefixed item, reader and My Library pages](0172-prefixed-item-reader-and-my-library-pages.md): every public item, the reader and My Library are served under a launched prefix; an untranslated item shows its own text there, unindexed; a prefixed item without a page redirects to its bare address; Continue from a saved note keeps the reader's saved place.

- [ADR-0173: Library localization record and publication history](0173-localization-record-and-publication-history.md): the server records whose text a localization holds and its English fingerprints, and an append-only versions table keeps every publication while reviewed text is protected from model writes.

- [ADR-0174: Unpublished items reach only their editors](0174-unpublished-items-reach-only-their-editors.md): one publication check refuses an unpublished item to anyone who may not edit it on the document resource, bibliography, reading data, version navigation and download credentials, as the reader already did.

- [ADR-0175: Scanned sources: links, identity and reconciliation](0175-scanned-sources-links-and-reconciliation.md): step 1's scanner ties versions to source objects through links of its own instead of the ADR-0048 binding and proof, keeps locator identity with provider ids as evidence, marks nothing missing without a completed scan and never rewrites an item it created.

- [ADR-0176: The durable job runner](0176-durable-job-runner.md): the durable job store becomes step 1's single bounded runner on WP-Cron and WP-CLI, with lazy composition, chained slices instead of lease renewal, a non-blocking tick lock, a WordPress loopback wake and one declared job-kind vocabulary.

- [ADR-0177: Analysing the files of a scanned source](0177-source-file-analysis.md): one analysis row per source object, found waiting by its observation revision, with XXH128 fingerprints, bounded parsing inside the job and a crashing file passed over after two runs.

- [ADR-0178: Grouping scanned files into works and matching them with the catalogue](0178-grouping-and-matching.md): files are grouped folder by folder into proposals a person decides on, matched by ISBN, DOI or title and author, and a folder is grouped again when its proposals no longer describe it.

- [ADR-0179: Setting up sources from the library](0179-source-setup-from-the-library.md): amends ADR-0026 so that an administrator may apply the source schema through a confirmed REST request.
- [ADR-0180: Reviewing proposals](0180-reviewing-proposals.md): decisions guarded by revisions, ignored files, matches judged when shown, and arrangements a scan keeps.
- [ADR-0181: Reading a file that stays in its source](0181-reading-linked-files.md): a `source_object` version is read and downloaded through its link from the checked handle, changed bytes under a published item are refused, and the stat fingerprint leaves the device number out.
- [ADR-0182: Drafts from proposals](0182-drafts-from-proposals.md): a job makes one draft per accepted work in one transaction with its linked versions, and a run can be taken back while the drafts are untouched; amends decision 5 of ADR-0175.
- [ADR-0183: Reconciling a source after a scan](0183-reconciling-a-source.md): absent files are looked for once more, a moved file keeps its item by its content, many absent files wait for a person, and changed content is held under a published item or when it may be another book; amends decisions 2 and 3 of ADR-0175.
- [ADR-0184: Talking to Nextcloud and WebDAV servers](0184-talking-to-nextcloud-and-webdav.md): address-checked and pinned requests through the WordPress HTTP API, listings read as a stream without a DTD, ranges that count only with the accepted ETag, and Login Flow v2 confined to the typed origin.
- [ADR-0185: Nextcloud and WebDAV folders as sources](0185-nextcloud-and-webdav-sources.md): one `webdav` source type, jobs that work against a source's files wherever they are, temporary copies for analysis, ranges with If-Match for reading, and connecting through Login Flow v2.
- [ADR-0186: Covers from files](0186-covers-from-files.md): the first page of a PDF and, for a source on another server, the image inside an EPUB are made into a cover while analysis has the file, and kept in protected storage by content hash.
- [ADR-0187: Online lookups by DOI and ISBN](0187-online-lookups.md): off by default per source, only the identifier is sent, an answer counts when its title or authors agree with the file, and it never replaces what the file says.
- [ADR-0188: Talking to S3-compatible storage](0188-talking-to-s3-storage.md): three requests signed without an SDK, the path signed as it is sent, listings resumed by the last key and never taken for whole unless the server says so, and a HEAD that finds nothing confirmed by a listing.
- [ADR-0189: A folder of a bucket as a source](0189-buckets-as-sources.md): one `s3` source type, a scan over the flat list of keys that goes on after the last one, one reader shared with WebDAV, and a connection that finds the region and addressing from what was pasted.
- [ADR-0190: A guided setup](0190-guided-setup.md): seven questions whose answers are applied through the existing setup stages one by one, with one undo for all of them; what it cannot answer goes to the advanced setup.
- [ADR-0191: Timed scans](0191-timed-scans.md): one recurring WP-Cron event per source, daily or weekly, is the setting; it does what "Scan now" does, and uninstalling removes it.
- [ADR-0192: Reading apps](0192-reading-apps.md): off until an administrator turns it on, one password per app that opens only the catalogue feed, its files and the reading position, two addresses, OPDS 1.2, and the site's own rules for what a person sees.
- [ADR-0193: The reading position, kept in step with reading apps](0193-reading-position-sync.md): KOReader's sync protocol under the catalogue page, places stored as each app sent them, books recognised by content, and an offer in the reader instead of a jump.
- [ADR-0194: Importing a catalogue file](0194-catalogue-files.md): a list of books in a file is one more source, its works are proposals without files in the same review, only taking them back undoes them, and what a person noted for themselves is never read.
- [ADR-0195: Removing a source](0195-removing-a-source.md): the source goes with its password, scans, review and untouched drafts, items that are in use stay without their file, a background job does it in repeatable steps, and the same folder added again can give them their files back.
- [ADR-0196: Retiring the unused import machinery](0196-retire-the-unused-import-machinery.md): the source and import code that no journey used is removed, the database schema stays, and the rules of ADR-0050 are kept as a document.
- [ADR-0197: Stored files, and the order in which storage changes](0197-stored-files.md): one record for each file and each use of it, five parts from seeing the files to S3, copying before deleting, and only a person deletes.
- [ADR-0198: Copying the files of a source into the Library](0198-copy-into-the-library.md): the version stays and its file changes place, the link stays as a copy, only items that somebody looks after, in slices and checked.
- [ADR-0199: Deleting stored files for good](0199-deleting-stored-files.md): who may be deleted, the search of the database, the claim under a lock, Drive's bin, and what survives an interruption.
- [ADR-0200: Files in a bucket](0200-files-in-a-bucket.md): private files of the Library at another address, one private bucket for a site, nothing overwritten, uploads through the server, no encryption of the Library's own.
- [ADR-0201: Moving stored files](0201-moving-stored-files.md): copied, checked and switched for every version at once, only versions' files, nothing deleted, and chosen chapter starts keep working.
- [ADR-0202: Uploads are private files](0202-uploads-are-private.md): the reading level is chosen after the upload, so an upload is stored as private and the Library hands it out by the item's own rules; in Drive it has a closed folder; without a private folder on the server, only a library for visitors goes on.
- [ADR-0203: Contents entries in search, and the people they name](0203-contents-entries-in-search-and-the-people-they-name.md): papers and chapters are found with their volume and page, where the volume itself is found; a self-mending index that is never evidence; a page for people whom only contents lists name; aliases count.
- [ADR-0204: A record of where a file came from](0204-a-record-of-where-a-file-came-from.md): one row for each arrival of a file, written once, with its name as it came, its way in and a hash; older files are marked as found later; only those who may edit the item see it.
- [ADR-0205: Library Doctor looks and changes nothing](0205-library-doctor.md): findings about what is broken, odd or missing, read when asked, only for items the person may edit and never another member's private ones; nothing is repaired or remembered.
- [ADR-0206: A new issue takes over what it shares with its periodical, once](0206-new-issues.md): copied into the new issue and visible there, the same number pointed out, one order of issues, one repeatable command for agents.
- [ADR-0207: Look before a merge, and say how sure we are who somebody is](0207-look-before-a-merge.md): a merge can be tried first, tables of contents are rewritten with it, old addresses lead on, and editors say how sure they are of a person, whose identifiers readers see once the person is confirmed.
- [ADR-0208: What a contents entry is, and where else the same work stands](0208-what-an-entry-is.md): a genre and a shared work beside the list, said by editors, named to readers only where they could find it.
- [ADR-0209: Editions made by machine](0209-editions-made-by-machine.md): a command that takes back what a program made of a file, a record of how, a state that hides it until somebody publishes it, the item's stated rights before that, and the same rights for a person and their agent.
- [ADR-0210: Listening](0210-listening.md): a page of its own for a recording, under the reader's rules, with chapters read from the file, short answers to open ranges and the place kept on the account.
- [ADR-0211: A library of its own](0211-a-library-of-its-own.md): a theme for sites that are only a library, an account menu and a start page that a theme asks for, an upgrade command, and a sealed image with its worker, backup and owner's code.
- [ADR-0212: Agents take in a library and check what was found](0212-agents-take-in-a-library.md): tools for sources and the review list, a sign-in that stays the person's, and passive checks of titles, people and years against the first pages, which never overwrite a person and can be taken back whole.
- [ADR-0213: Links for people without an account](0213-links-for-people-without-an-account.md): links with a name and a last day, made on request and kept only as a fingerprint, that open what their maker may pass on, on a page of their own, and end together with the addresses of the files.
- [ADR-0214: People come in by invitation](0214-people-come-in-by-invitation.md): a link of an administrator that works once within seven days, makes one account of one of three roles, and is not there where a community plugin or a host takes members in; mail is an extra.
- [ADR-0215: A setup in one go](0215-a-setup-in-one-go.md): one routine for the screen, a command and agents, only while the setup is open; two questions for a library of one person; a notice that leads there; and the catalogue keeps its own address as the front page of a site.
- [ADR-0216: The uploads of a closed library open with a key of the day](0216-uploads-of-a-closed-library.md): in a library of its own the web server gives covers only to a browser that is logged in, by comparing a key, without starting WordPress; a visitor with a link gets addresses that ask for themselves.
- [ADR-0217: An image that follows WordPress by itself, and one command for each thing](0217-an-image-that-follows-wordpress.md): the image is made of an attested release, tried on two architectures and made again when WordPress or PHP are repaired; a script beside the compose file starts, updates, goes back, backs up and restores.
- [ADR-0218: A library moves whole, with its accounts and keys](0218-a-library-moves-with-its-accounts.md): one kind of file takes a library from an ordinary WordPress into the image and back, with accounts, files, links and keys; only a new site is replaced, in one step once everything is ready beside it.
- [ADR-0219: A closed catalogue keeps its names to itself](0219-names-in-a-closed-catalogue.md): while the catalogue is for members, strangers are told of a collection or a subject only when it stands with a work that was made public by itself.
- [ADR-0220: What an account sees can be chosen](0220-what-an-account-sees-can-be-chosen.md): everything, or chosen collections and categories with all beneath them; a choice only takes away, never hides what strangers see, and answers for the rest as if it were not there; librarians have no limit.
- [ADR-0221: A library of one's own starts differently](0221-a-library-of-ones-own.md): where a person keeps a library for themselves, personal ratings are on and recommendations off until somebody chooses; a rating is a person's own and nobody else sees it.
- [ADR-0222: Where details came from, and others in their place, from the page of an item](0222-details-and-cover-from-the-page-of-an-item.md): each detail with the place it came from, a look in the book catalogues, and only what somebody ticks is replaced; the server keeps the values, and translators and editors stay.
- [ADR-0223: The library by the folders its files lie in](0223-the-library-by-its-folders.md): for people who manage sources, one level at a time with the works they see; a folder named after its only work is shown as that work; a folder can be made a collection, once.
- [ADR-0224: A library can present one person](0224-a-library-that-presents-one-person.md): somebody of the catalogue whose photograph stands beside the library's name, with the start of their biography above the catalogue, their own page under "About", and nothing for strangers of a closed library.
- [ADR-0225: Accounts can be looked after in the Library](0225-accounts-looked-after-in-the-library.md): adding somebody with a password they have to change, their role, a new password, closing an account, and one's own name, picture and password, without WordPress's administration and without mail; off where somebody else keeps the accounts
- [ADR-0226: People can keep books of their own in a library they share](0226-books-of-ones-own.md): a switch with which a private work is found only by its owner and by whom it was lent to, also not by librarians and administrators; everybody else is told that there is no such work, and the catalogue offers one's own, what others share and what is for everybody
- [ADR-0227: Sources can belong to somebody](0227-sources-that-belong-to-somebody.md): an owner for a source folder or bucket, works written as that person and starting private, matching that leaves out another's private works, administrators only looking after sources while one belongs to somebody, folders shown to their owner, and ownership handed over when an account closes
- [ADR-0228: What is taken from Wikimedia](0228-what-is-taken-from-wikimedia.md): photographs, first lines, dates and numbers of authors, looked up only after a switch, chosen by somebody or taken alone where two ways lead to the same entry, with maker and licence kept and shown, and never over what somebody wrote.
- [ADR-0229: A folder of Google Drive as a source](0229-a-folder-of-google-drive-as-a-source.md): the connection for uploads used for reading too, paths made of names with the file's number where two are alike, Drive's MD5 for the version, a look after the bytes, the library's own folders left out, and one walk through folders shared with WebDAV.
- [ADR-0230: Uploads in a Nextcloud](0230-uploads-in-a-nextcloud.md): the one place outside the server is a bucket or a folder that the Library makes in a Nextcloud, with the same references for both, large files in parts, and no source that reads it.
- [ADR-0231: Kindle and DjVu files are read as what they resemble](0231-more-formats-to-read.md): a MOBI or AZW3 becomes an EPUB in the browser and a DjVu is drawn page by page, so places, notes and everything around them stay of the two kinds that there are; the server sends the file as it is.
- [ADR-0232: Files that agents send](0232-files-that-agents-send.md): an agent asks for an address for one file, sends the bytes there, and the ordinary upload puts it wherever the library keeps its files.
- [ADR-0233: Uploading a folder](0233-uploading-a-folder.md): a folder from somebody's computer becomes a source of its own, is read like any other, and its files then move to where uploads go.
- [ADR-0234: Notes that are spoken](0234-notes-that-are-spoken.md): speech becomes text in the reader's own browser, with a program in the package and language packs that an administrator gets once, and no sound leaves the device.
- [ADR-0235: A server that writes notes down](0235-a-server-that-writes-notes-down.md): a speech service that an administrator names can write down spoken notes beside the reader's own device, after each person agreed, and the library passes the recording on without keeping it.
- [ADR-0236: Notes look the way they are written](0236-notes-look-as-they-are-written.md): the field of a note shows bold words bold and lists as lists, grows with its text, and still keeps plain text with a few signs
- [ADR-0237: A box highlights a passage](0237-a-box-highlights-a-passage.md): with the marker on, one rough box saves the sentences it means as an ordinary highlight, a tap still goes through to the page, and what cannot be sent waits
- [ADR-0238: A folder of recordings is one book](0238-a-folder-of-recordings-is-one-book.md): the files of an audiobook are parts of one version with one timeline, the scan reads them by short pieces, and a sample stands in for the hash

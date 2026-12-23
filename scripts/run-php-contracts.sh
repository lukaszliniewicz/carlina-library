#!/usr/bin/env bash

set -euo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
project_dir="$(cd "${script_dir}/.." && pwd)"
cd "${project_dir}"

php_tests=(
  tests/cover-fetch-regression.php
  tests/cover-import-regression.php
  tests/encryption-helper-regression.php
  tests/date-helper-compatibility.test.php
  tests/product-name.test.php
  tests/reader-format-helper.test.php
  tests/library-display-assets-test.php
  tests/lms-document-upload-lifecycle.test.php
  tests/upload-version-persistence.test.php
  tests/upload-staging-persistence-regression.php
  tests/uploads-preview-temp-path-regression.php
  tests/uploads-subtitle-temp-load-regression.php
  tests/uploads-lms-claim-routing-regression.php
  tests/uploads-staging-authority-regression.php
  tests/lms-material-metadata-policy.test.php
  tests/lms-reader-preview.test.php
  tests/public-document-resource.test.php
  tests/version-navigation-service.test.php
  tests/sharing-token-regression.php
  tests/share-notification-queue-regression.php
  tests/share-notification-delivery-regression.php
  tests/share-notification-access-regression.php
  tests/item-input-contract.test.php
  tests/youtube-alias-retirement-contract.test.php
  tests/translation-retirement.test.php
  tests/translation-retirement-cli-stages.test.php
  tests/reading-apps.test.php
  tests/activity-boundary-regression.php
  tests/transaction-state.test.php
  tests/upgrade-lock-exclusivity.test.php
  tests/course-resource-copy.test.php
  tests/course-resource-copy-processing.test.php
  tests/course-resource-copy-projection.test.php
  tests/item-command-service.test.php
  tests/item-order-service.test.php
  tests/localization-stale-write.test.php
  tests/localization-source-hash.test.php
  tests/parent-date-completion.test.php
  tests/hierarchy-reference-completion.test.php
  tests/canonical-subtitle-completion.test.php
  tests/media-variant-completion.test.php
  tests/item-file-service.test.php
  tests/rest-item-files-controller.test.php
  tests/mcp-epub-upload.test.php
  tests/item-file-storage-lock.test.php
  tests/item-activity-command.test.php
  tests/highlights-contract.test.php
  tests/author-identity-command.test.php
  tests/lms-author-identity-adapter.test.php
  tests/author-service-sql-boundary-regression.php
  tests/author-rest-boundary-regression.php
  tests/author-list-batch.test.php
  tests/item-permalink-numeric-slug.test.php
  tests/author-avatar-value-contract.test.php
  tests/author-biography-value-contract.test.php
  tests/item-read-biography-value-regression.php
  tests/author-lms-courses-regression.php
  tests/comment-mutation-regression.php
  tests/comment-events-adapter-contract.test.php
  tests/item-activity-mutation-regression.php
  tests/item-activity-cleanup-regression.php
  tests/activity-partial-host-integration-regression.php
  tests/buddypress-integration-regression.php
  tests/activity-card-localisation.test.php
  tests/collection-preview-selection-regression.php
  tests/collection-preview-shortcode.test.php
  tests/collection-preview-read-service.test.php
  tests/language-normalization-regression.php
  tests/content-language-control-contract.test.php
  tests/frontend-host-adapter-contract.test.php
  tests/frontend-rtl-style-contract.test.php
  tests/catalogue-seed-service.test.php
  tests/catalogue-card-projection.test.php
  tests/public-read-cache.test.php
  tests/script-translation-file.test.php
  tests/public-fallback-presentation.test.php
  tests/first-paint.test.php
  tests/collections-rest-read-boundary-regression.php
  tests/collection-sharing-inheritance-regression.php
  tests/collection-item-list-regression.php
  tests/document-resource-share-token.test.php
  tests/translation-relatives.test.php
  tests/item-share-token-lifecycle.test.php
  tests/collections-rest-mutation-boundary-regression.php
  tests/collection-record-service-regression.php
  tests/sharing-input-regression.php
  tests/sharing-service-regression.php
  tests/collection-deletion-service-regression.php
  tests/collection-membership-service-regression.php
  tests/group-collection-cleanup-regression.php
  tests/cover-derivative-durability-regression.php
  tests/cover-media-lifecycle-regression.php
  tests/periodical-cover-collage-contract.test.php
  tests/periodical-cover-followup-regression.php
  tests/periodical-cover-cli-completion.test.php
  tests/cover-migration-durability-regression.php
  tests/google-drive-bounded-download.test.php
  tests/google-drive-folder-client-availability.test.php
  tests/item-pdf-cover-service.test.php
  tests/pdf-cover-temp-cleanup.test.php
  tests/poppler-pdf-renderer.test.php
  tests/pdf-cover-poppler-integration.test.php
  tests/epub-validator-regression.php
  tests/epub-extractor-regression.php
  tests/external-media-cleanup-regression.php
  tests/capability-contract.test.php
  tests/capability-adoption-plan-contract.test.php
  tests/preset-contract.test.php
  tests/exposure-preview-contract.test.php
  tests/directory-adapter-contract.test.php
  tests/default-type-seed-ownership-regression.php
  tests/item-creator-presentation-adapter-contract.test.php
  tests/creator-profile-field-visibility-contract.test.php
  tests/membership-adapter-contract.test.php
  tests/group-adapter-contract.test.php
  tests/item-collection-relationship-boundary-regression.php
  tests/item-write-relationship-failure-regression.php
  tests/item-write-translation-group-regression.php
  tests/feature-registry-contract.test.php
  tests/gdrive-adoption-regression.php
  tests/gdrive-processing-durability-regression.php
  tests/auxiliary-upload-durability-regression.php
  tests/google-oauth-credential-migration-regression.php
  tests/google-secret-option-autoload-contract.test.php
  tests/google-token-coordinator-regression.php
  tests/google-refresh-publication-regression.php
  tests/quick-filter-service.test.php
  tests/settings-lock-regression.php
  tests/installation-context-contract.test.php
  tests/installation-lifecycle-contract.test.php
  tests/source-boundary-contract.test.php
  tests/ordered-spool-producer-contract.test.php
  tests/private-sqlite-spool-state.test.php
  tests/gnu-find-listing-runner.test.php
  tests/linux-sqlite-find-producer.test.php
  tests/local-mount-configuration-allowlist.test.php
  tests/local-mount-ready-spool-scan-enumerator.test.php
  tests/local-mount-scan-enumerator.test.php
  tests/local-mount-source.test.php
  tests/source-roots-reader.test.php
  tests/direct-source-admission-contract.test.php
  tests/direct-source-registry.test.php
  tests/direct-source-delivery-proof-contract.test.php
  tests/direct-source-delivery-proof-store.test.php
  tests/local-mount-direct-delivery-service.test.php
  tests/source-import-direct-probe-authority-contract.test.php
  tests/local-private-blob-store.test.php
  tests/local-private-delivery-service.test.php
  tests/durable-job-handler-registry.test.php
  tests/durable-job-database-store.test.php
  tests/durable-job-execution-contract.test.php
  tests/durable-job-executor.test.php
  tests/durable-job-runner.test.php
  tests/durable-job-runner-trigger.test.php
  tests/source-discovery-handler.test.php
  tests/source-analysis-job-handler.test.php
  tests/source-reconciliation-job-handler.test.php
  tests/source-reconciliation-model.test.php
  tests/source-matching-job-handler.test.php
  tests/source-lookups.test.php
  tests/catalogue-work-matcher.test.php
  tests/catalogue-ris-reader.test.php
  tests/catalogue-bibtex-reader.test.php
  tests/sources-cli.test.php
  tests/source-service.test.php
  tests/sources-rest.test.php
  tests/source-connections.test.php
  tests/source-bucket-connections.test.php
  tests/supervised-php-child-protocol.test.php
  tests/supervised-php-child-runner.test.php
  tests/managed-copy-job-contract.test.php
  tests/managed-copy-supervised-job-handler.test.php
  tests/managed-copy-job-child.test.php
  tests/managed-copy-job-child-composer.test.php
  tests/source-scan-store.test.php
  tests/source-link-store.test.php
  tests/source-secret-key.test.php
  tests/source-egress.test.php
  tests/source-http.test.php
  tests/webdav-client.test.php
  tests/s3-client.test.php
  tests/source-webdav-scan.test.php
  tests/source-s3-scan.test.php
  tests/webdav-configuration.test.php
  tests/nextcloud-login.test.php
  tests/source-file-reader.test.php
  tests/linked-file-service.test.php
  tests/linked-file-webdav.test.php
  tests/source-file-metadata.test.php
  tests/catalogue-text.test.php
  tests/catalogue-csv-reader.test.php
  tests/catalogue-record.test.php
  tests/catalogue-import.test.php
  tests/source-work-grouper.test.php
  tests/source-object-analysis-store.test.php
  tests/source-proposal-store.test.php
  tests/source-review-store.test.php
  tests/source-proposals-rest.test.php
  tests/source-apply-job-handler.test.php
  tests/source-draft-service.test.php
  tests/source-cover.test.php
  tests/source-covers-from-files.test.php
  tests/source-regrouping.test.php
  tests/source-folder-store.test.php
  tests/source-scan-analysis-store.test.php
  tests/local-mount-source-analyzer.test.php
  tests/local-mount-import-reader.test.php
  tests/source-import-review-contract.test.php
  tests/source-import-review-journal-contract.test.php
  tests/source-import-review-journal.test.php
  tests/source-import-review-authority.test.php
  tests/source-import-application-contract.test.php
  tests/direct-source-import-application-execution-contract.test.php
  tests/source-import-application-reconciliation-contract.test.php
  tests/catalogue-import-policy-contract.test.php
  tests/catalogue-import-policy-service.test.php
  tests/catalogue-asset-binding-resolver.test.php
  tests/blob-store-registry.test.php
  tests/source-import-application-journal-contract.test.php
  tests/source-import-application-journal.test.php
  tests/direct-source-import-application-composer.test.php
  tests/source-import-managed-copy-handler.test.php
  tests/source-import-managed-copy-reconciler.test.php
  tests/source-scan-spool-store.test.php
  tests/source-boundary-migration-regression.php
  tests/source-configuration-store.test.php
  tests/source-secret-boundary-regression.php
  tests/source-secret-native-primitive-regression.php
  tests/source-registry.test.php
  tests/catalogue-asset-binding-contract.test.php
  tests/source-retention-review-contract.test.php
  tests/source-retention-local-stat-contract.test.php
  tests/source-retention-quarantine-contract.test.php
  tests/source-retention-journal-contract.test.php
  tests/source-retention-journal.test.php
  tests/source-retention-local-stat-composer.test.php
  tests/source-retention-quarantine-composer.test.php
  tests/managed-blob-cleanup-request-contract.test.php
  tests/managed-blob-cleanup-request-journal.test.php
  tests/setup-state-contract.test.php
  tests/public-presentation-contract.test.php
  tests/catalogue-site-text.test.php
  tests/setup-preview-rest-contract.test.php
  tests/setup-adoption-contract.test.php
  tests/setup-adoption-role-capability-contract.test.php
  tests/wordpress-version-requirement.test.php
  tests/plugin-bootstrap-lifecycle-contract.test.php
  tests/uninstall-retention-contract.test.php
  tests/privacy-service-contract.test.php
  tests/reader-contents-depth-retirement.test.php
  tests/search-query-bootstrap-regression.php
  tests/item-read-sql-boundary-regression.php
  tests/item-read-policy-boundary-regression.php
  tests/item-read-coverless-thumbnail-regression.php
  tests/item-edit-read-context-regression.php
  tests/item-edit-hierarchy-batch-regression.php
  tests/item-outline-cursor-regression.php
  tests/item-read-enrichment-failure-regression.php
  tests/item-read-recursive-media-projection-regression.php
  tests/item-read-source-locator.test.php
  tests/opds-catalogue-query.test.php
  tests/opds-feed.test.php
  tests/opds-lists.test.php
  tests/reading-sync.test.php
  tests/item-read-editable-canonical-media-regression.php
  tests/item-read-content-policy-boundary-regression.php
  tests/item-cover-policy-boundary-regression.php
  tests/item-write-visibility-containment-regression.php
  tests/editorial-recommendations.test.php
  tests/lms-authority-boundary.test.php
  tests/lms-authoring-adapter-contract.test.php
  tests/lms-authoring-upload-revalidation.test.php
  tests/lms-resource-copy-principal.test.php
  tests/youtube-upload-language-regression.php
  tests/lms-upload-authority-regression.php
  tests/youtube-link-staging-regression.php
  tests/lms-catalogue-authority-regression.php
  tests/lms-download-permissions.test.php
  tests/lms-editor-authority-regression.php
  tests/lms-network-search-authority-regression.php
  tests/network-search-source-label-regression.php
  tests/network-search-result-text-regression.php
  tests/lms-projection-staging.test.php
  tests/lms-projection-withdrawal.test.php
  tests/lms-projection-version-admission.test.php
  tests/lms-caption-contract.test.php
  tests/lms-caption-lifecycle-hotfix.test.php
  tests/lms-caption-provider-classification-regression.php
  tests/lms-caption-helper-regression.php
  tests/lms-projection-deferred-captions.test.php
  tests/youtube-caption-quota.test.php
  tests/lms-public-cache-authority-regression.php
  tests/public-cache-helper-regression.php
  tests/lms-reference-deletion.test.php
  tests/lms-source-subtitle-revision.test.php
  tests/lms-source-subtitle-revision-owner.test.php
  tests/lms-source-subtitle-revision-authority.test.php
  tests/lms-drive-subtitle-regression.php
  tests/subtitle-archive-folder-contract.test.php
  tests/lms-upload-lifecycle.test.php
  tests/youtube-upload-attestation.test.php
  tests/lms-primary-caption-delivery.test.php
  tests/lms-localization-publish-authority.test.php
  tests/localization-migration-current-retirement.test.php
  tests/localization-media-regression.php
  tests/localization-rest-boundary-regression.php
  tests/localization-service-sql-boundary-regression.php
  tests/localization-decoration-batch.test.php
  tests/localization-feature-gates.test.php
  tests/localization-record.test.php
  tests/localization-record-backfill.test.php
  tests/localization-projection-record.test.php
  tests/translation-review-provider.test.php
  tests/translation-review-cli.test.php
  tests/translation-contract-pin.test.php
  tests/translation-contract-r4.test.php
  tests/translation-contract-r5.test.php
  tests/review-contract-pin.test.php
  tests/public-equivalents-contract.test.php
  tests/public-equivalents-revision.test.php
  tests/translation-run-domain.test.php
  tests/translation-run-rest-controller.test.php
  tests/translation-run-service.test.php
  tests/translation-runs-schema-readiness.test.php
  tests/language-label-registry.test.php
  tests/mcp-server.test.php
  tests/mcp-compact-content.test.php
  tests/mcp-schema-contract.test.php
  tests/mcp-translation-forwarding.test.php
  tests/mcp-actor-resolution.test.php
  tests/mcp-rate-limit.test.php
  tests/mcp-capability-manifest.test.php
  tests/mcp-help-resources.test.php
  tests/mcp-round2-contract.test.php
  tests/mcp-reader-links.test.php
  tests/mcp-neutral-integrations.test.php
  tests/mcp-provider-availability.test.php
  tests/mcp-group-hardening-regression.php
  tests/mcp-oauth-manifest.test.php
  tests/mcp-oauth-projection.test.php
  tests/oauth-delegation-source-context.test.php
  tests/delegated-upload-service.test.php
  tests/delegated-upload-lms-authority.test.php
  tests/mcp-permission-policy-absent.test.php
  tests/document-bibliography-mcp.test.php
  tests/mcp-private-pdf-import-service.test.php
  tests/private-pdf-staging-privacy.test.php
  tests/media-capability-regression.php
  tests/media-oauth-capability.test.php
  tests/lms-working-media-capability.test.php
  tests/media-capability-policy-regression.php
  tests/media-deletion-lifecycle.test.php
  tests/media-version-persistence-regression.php
  tests/item-youtube-projection-regression.php
  tests/toc-author-reference-guard.test.php
  tests/rest-version-tocs-controller.test.php
  tests/version-toc-service.test.php
  tests/version-toc-extractor.test.php
  tests/migration-lifecycle-failure-regression.php
  tests/media-storage-regression.php
  tests/media-storage-reconciliation.test.php
  tests/preview-cleanup.test.php
  tests/local-storage-upload-ownership.test.php
  tests/local-storage-protected-root.test.php
  tests/migration-storage-reference-safety-regression.php
  tests/moderation-transition-regression.php
  tests/phase0-contract-inventory.test.php
  tests/phase2-comment-access.test.php
  tests/phase2-safe-http-integration.test.php
  tests/policy-legacy-matrix.test.php
  tests/policy-observability-contract.test.php
  tests/policy-optional-integrations.test.php
  tests/production-fixture-sanitizer-contract.test.php
  tests/reader-delivery-regression.php
  tests/reader-citation-projection.test.php
  tests/reading-workspace-migration-regression.php
  tests/reading-workspace-regression.php
  tests/reconciliation-youtube-regression.php
  tests/video-storage-audit-regression.php
  tests/youtube-conversion-plan-regression.php
  tests/youtube-conversion-apply-regression.php
  tests/youtube-conversion-completion-regression.php
  tests/youtube-conversion-plan-cli-regression.php
  tests/youtube-conversion-manifest-file-regression.php
  tests/youtube-conversion-cli-regression.php
  tests/reconciliation-legacy-schema.test.php
  tests/rest-controller-regressions.php
  tests/resource-translation-backend.test.php
  tests/router-sql-boundary-regression.php
  tests/search-digest-boundary-regression.php
  tests/searches-rest-boundary-regression.php
  tests/article-lookup-provider-regression.php
  tests/book-provider-reliability-regression.php
  tests/seo-discovery-boundary-regression.php
  tests/settings-admin-boundary-regression.php
  tests/settings-rest-boundary-regression.php
  tests/catalogue-export-service-regression.php
  tests/catalogue-export-rest-boundary-regression.php
  tests/catalogue-export-cli-regression.php
  tests/shared-access-upgrade-regression.php
  tests/shortcode-presentation-regression.php
  tests/staged-upload-cancellation-contract.test.php
  tests/taxonomy-rest-boundary-regression.php
  tests/taxonomy-service-sql-boundary-regression.php
  tests/uploads-media-delivery-regression.php
  tests/upload-encryption-staging-regression.php
  tests/bookmark-service-regression.php
  tests/user-workspace-regression.php
  tests/wp-cli-synopsis-contract.test.php
  tests/wp-cli-exit-status-contract.test.php
  tests/google-drive-client-guard.test.php
  tests/google-drive-client-http-timeout.test.php
  tests/google-drive-provider-hardening.test.php
  tests/google-authorization-shared-contract.test.php
  tests/database-schema-parity-contract.test.php
  tests/item-file-service-decomposition-contract.test.php
  tests/locked-journal-database-contract.test.php
  tests/uploads-controller-decomposition-contract.test.php
  tests/input-helpers.test.php
  tests/db-result.test.php
  tests/files-write-exact.test.php
  tests/input-unslash-guard.test.php
  tests/permissions-explicit-principal.test.php
  tests/activity-card-comment-reads.test.php
  tests/catalogue-discovery-author-attribution.test.php
)

for test_file in "${php_tests[@]}"; do
  php -d error_reporting=E_ALL -d display_errors=1 "${test_file}"
done

# A host that preloaded a revision-1 contract must report not ready, not fatal.
php -d error_reporting=E_ALL -d display_errors=1 tests/translation-run-service.test.php --revision-1

# A revision-2 contract without the lean API must report not ready, not fatal.
php -d error_reporting=E_ALL -d display_errors=1 tests/translation-run-service.test.php --revision-2

# A revision 4 contract without selector or cursor methods must report not ready.
php -d error_reporting=E_ALL -d display_errors=1 tests/translation-run-service.test.php --revision-3-no-selector

# A revision 4 contract without the probe chooser keeps translation ready and refuses a check run.
php -d error_reporting=E_ALL -d display_errors=1 tests/translation-run-service.test.php --revision-4-no-probes

# Optional caption classifiers retain finite errors across partial host variants.
for caption_classifier_mode in absent missing magic synthetic; do
  php -d error_reporting=E_ALL -d display_errors=1 tests/lms-caption-provider-classification-regression.php "${caption_classifier_mode}"
done

# Exercise native converter admission, finite failures and the existing editor fallback.
php -d error_reporting=E_ALL -d display_errors=1 tests/cover-media-lifecycle-regression.php --cwebp
php -d error_reporting=E_ALL -d display_errors=1 tests/cover-media-lifecycle-regression.php --cwebp-unavailable

# Keep existing Library adapters compatible with hosts predating passive inspection.
php -d error_reporting=E_ALL -d display_errors=1 tests/oauth-delegation-source-context.test.php --legacy-host

# A missing optional extension retains strict behavior; a malformed one fails closed.
for upload_gateway_mode in --legacy-mode --malformed-method-mode; do
  php -d error_reporting=E_ALL -d display_errors=1 tests/lms-authoring-upload-revalidation.test.php "${upload_gateway_mode}"
done

# Prove media authority with the salt fallback and absent optional boundaries.
php -d error_reporting=E_ALL -d display_errors=1 tests/media-capability-policy-regression.php --fallback-salt
php -d error_reporting=E_ALL -d display_errors=1 tests/media-capability-policy-regression.php --no-host
php -d error_reporting=E_ALL -d display_errors=1 tests/media-capability-policy-regression.php --no-edit-helper

# Optional private-copy contracts must also refuse incomplete installations.
for copy_mode in --gateway-absent --missing-copy-read --incompatible-importer --missing-import-predicate; do
  php -d error_reporting=E_ALL -d display_errors=1 tests/course-resource-copy.test.php "${copy_mode}"
done
for copy_projection_mode in --missing-copy-service --incompatible-gateway; do
  php -d error_reporting=E_ALL -d display_errors=1 tests/course-resource-copy-projection.test.php "${copy_projection_mode}"
done

# Exercise absent and metadata-only policy hosts without weakening TOC access.
php -d error_reporting=E_ALL -d display_errors=1 tests/rest-version-tocs-controller.test.php --policy-absent
php -d error_reporting=E_ALL -d display_errors=1 tests/rest-version-tocs-controller.test.php --content-policy-absent

# Exercise the genuinely partial BuddyPress host boundary as well as the
# normal moderation compatibility suite.
php -d error_reporting=E_ALL -d display_errors=1 tests/moderation-transition-regression.php --partial-actor-host
php -d error_reporting=E_ALL -d display_errors=1 tests/comment-mutation-regression.php --partial-actor-host
php -d error_reporting=E_ALL -d display_errors=1 tests/comment-mutation-regression.php --partial-clock-host
php -d error_reporting=E_ALL -d display_errors=1 tests/comment-mutation-regression.php --no-notification-host

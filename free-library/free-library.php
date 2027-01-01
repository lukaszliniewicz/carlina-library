<?php
/**
 * Plugin Name: Carlina Library
 * Plugin URI:  https://github.com/lukaszliniewicz/carlina-library
 * Update URI:  https://github.com/lukaszliniewicz/carlina-library
 * Description: Carlina Library is a configurable WordPress library, reader, and research workspace with optional host integrations. Frontend via [free_library].
 * Version:     1.7.205
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Author:      Lukasz Liniewicz
 * Author URI:  https://github.com/lukaszliniewicz
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: free-library
 * Domain Path: /languages
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// The plugin targets WordPress 6.9 and works with text in every script. On an
// older installation, or without PHP's mbstring, report it to an administrator
// and stop before loading runtime code that depends on them.
$free_library_wordpress_is_old = version_compare( (string) ( $GLOBALS['wp_version'] ?? '0' ), '6.9', '<' );
if ( $free_library_wordpress_is_old || ! function_exists( 'mb_convert_case' ) ) {
	// Helpers load after this early check, so resolve the name defensively:
	// an installation can still filter it when the helper is available.
	$free_library_product_name = function_exists( 'free_library_product_name' ) ? free_library_product_name() : 'Carlina Library';
	$free_library_refusal = static function () use ( $free_library_product_name, $free_library_wordpress_is_old ): string {
		global $wp_version;
		return $free_library_wordpress_is_old
			? sprintf(
				/* translators: 1: product name, 2: installed WordPress version, 3: required WordPress version. */
				__( '%1$s requires WordPress %3$s or later. This site runs WordPress %2$s, so %1$s is inactive until WordPress is updated.', 'free-library' ),
				$free_library_product_name,
				is_string( $wp_version ) ? $wp_version : '',
				'6.9'
			)
			: sprintf(
				/* translators: %s: product name. */
				__( '%s stays inactive because PHP on this server lacks the mbstring extension. Your web host can switch it on.', 'free-library' ),
				$free_library_product_name
			);
	};
	$free_library_refusal_notice = static function () use ( $free_library_refusal ): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $free_library_refusal() ) );
		}
	};
	add_action( 'admin_notices', $free_library_refusal_notice );
	add_action( 'network_admin_notices', $free_library_refusal_notice );
	// WordPress would otherwise list the plugin as active, although it has made none of its tables.
	$free_library_refuse_activation = static function () use ( $free_library_refusal ): void {
		wp_die( esc_html( $free_library_refusal() ), '', array( 'back_link' => true ) );
	};
	register_activation_hook( __FILE__, $free_library_refuse_activation );
	if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
		WP_CLI::warning(
			$free_library_wordpress_is_old
				? sprintf( '%s requires WordPress 6.9 or later; this site runs WordPress %s.', $free_library_product_name, (string) ( $GLOBALS['wp_version'] ?? '' ) )
				: sprintf( '%s needs the PHP extension mbstring, which this server does not have.', $free_library_product_name )
		);
	}
	return;
}

define( 'FREE_LIBRARY_VERSION', '1.7.205' );
define( 'FREE_LIBRARY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FREE_LIBRARY_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FREE_LIBRARY_PREFIX', 'free_library' ); // Note: using underscore for CPT/Tax/meta, hyphen for CSS/JS/functions.

require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-appearance.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-localisation.php';

// Include core files.
if ( file_exists( FREE_LIBRARY_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once FREE_LIBRARY_PLUGIN_DIR . 'vendor/autoload.php';
}
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-database.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-shortcode.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-account-menu.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-comment-policy.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-frontend-assets.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-capability.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-lms-projection-classifier.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-version-withdrawal.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-derived-editions.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-recording-parts.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-lms-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-lms-authoring-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-membership-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-app-connection-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-app-access.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-document-fingerprints.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-app-positions.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-files-table.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-file-references.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-file-uses.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-files-look.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-file-eligibility.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-file-search.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-files-deletion.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-files-moving.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-stored-files.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-doctor.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-edition-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-group-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-directory-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-creator-presentation-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-policy-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/free-library-helpers.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-recommendations.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-settings.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-start-page.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-setup-notice.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-update-notice.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-oauth-credentials.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-authorization.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-token-coordinator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-drive-api.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-youtube-api.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-bp-integration.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-rest-api.php'; // Main loader.
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-mcp-server.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-delegated-uploads-controller.php';
Free_Library_MCP_Connect_Adapter::register();

// New Core Classes.
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-input.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-db-result.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-files.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-type-registry.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-capability-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-capability-adoption-plan.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-preset-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-role-capability.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-exposure-preview.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-state.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-public-presentation.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-catalogue-site-text.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-page.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-plan-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-journal.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-adoption-visibility.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-installation-context.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-installation-lifecycle.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-setup-run.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-feature-registry.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-policy-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-policy-observability.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-configuration-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-catalogue-source.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-durable-job-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-durable-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-source-configuration-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-source-secret-key-provider.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-canonical-json.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-scalar-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-local-mount-configuration-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-webdav-configuration-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-local-mount-allowlist.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-local-mount-source.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-roots-reader.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-configuration-handler-registry.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-boundary-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-durable-job-handler-registry.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-durable-job-database-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-durable-job-execution-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-durable-job-executor.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-durable-job-runner.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-durable-job-runner-trigger.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-scan-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-link-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/trait-free-library-source-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-object-analysis-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-proposal-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-work-payload.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-review-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-scan-session-enumerator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-local-mount-scan-enumerator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-boundary-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-boundary-migration.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-configuration-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-secret-crypto.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-secret-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-registry.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-secret-key.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-egress.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-source-http-port.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-remote-source-client.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-storage-client.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-http.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/trait-free-library-remote-source-answers.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-webdav-client.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-s3-signer.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-s3-client.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-webdav-storage-client.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-s3-configuration-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-source-scan-enumerator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/interface-free-library-source-files.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-local-source-files.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-webdav-scan-enumerator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-s3-scan-enumerator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-remote-source-files.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-opener.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-nextcloud-login.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-composition.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-source-connections.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-source-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/interface-free-library-open-file.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-open-handle.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-open-drive-file.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-stored-file.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-open-remote-file.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-linked-file-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-bucket-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/trait-free-library-source-job.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-discovery-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-analysis-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-catalogue-work-matcher.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-lookup-rules.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-lookup-client.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-lookup-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-matching-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-enrichment-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-reconciliation-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-file-presence.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-reconciliation-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-apply-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-apply-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-removal-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-removal-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-file-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-version-toc-rebind.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-copy-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-copy-runs.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-copy-into-library.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-source-copying.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-copy-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-migration.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-migration-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-router.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-privacy-service.php';

require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-bibliographic-identifiers.php';

// New Services.
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-taxonomy-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-structure-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-epub-validator.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-epub-extractor.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-source-cover-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-source-cover-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-source-draft-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-external-media-cleanup.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-storage-migration.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-cover-derivatives.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-periodical-cover-collage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-author-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-transaction-state.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-sharing-token.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-public-cache-completion.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-bookmark-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-ratings.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-collection-record-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-sharing-removal-input.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-sharing-input.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-sharing-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-share-notification-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-share-notification-access.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-share-notification-queue.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-share-notification-presentation.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-share-notification-bp-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-share-notification-delivery.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-collection-deletion-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-collection-membership-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-group-collection-cleanup.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-translation-retirement.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-youtube-link-staging.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-lms-author-identity-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-term-input-contract.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-search-query.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-network-author-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-document-files.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-read-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-opds-xml.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-opds-groups.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-opds-cover.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-opds-feed.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-opds.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-shared-page.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-invited-page.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-reading-sync.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-write-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-bibliography-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-document-resource-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-course-resource-copy-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-localization-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-public-equivalents.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-translation-run-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-translation-review-provider.php';
Free_Library_Translation_Review_Provider::register_hooks();
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-command-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-highlight-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-issues.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-activity-command.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-reconciliation.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-reading-workspace-migration.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-pdf-cover-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-version-toc-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-contents-index.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-contents-search.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-contributions.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-origins.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-details.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-source-folders.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-author-identifiers.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-author-addresses.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-people-lookup-client.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-people-lookup-store.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-people-photo-fetcher.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-people-lookup.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-speech-models.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-speech-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-presented-person.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-people-lookup-job-handler.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-pdf-outline-extractor.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-file-format.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-file-reader.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-stored-text.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-person-name.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-same-person.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-issue-number.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-issue-order.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-page-text.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-file-metadata.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-recording-metadata.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-recording-grouper.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-title-text.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-source-work-grouper.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-version-navigation-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-lms-reader-preview-service.php';

// Register a canonical provider only when the host search contract exists.
// The Library remains independently activatable when the host is unavailable.
add_action(
	'plugins_loaded',
	static function () {
		if ( ! interface_exists( 'IARF_Search_Provider' ) ) {
			return;
		}
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-network-search-provider.php';
		add_filter(
			'iarf_network_search_providers',
			static function ( $providers ) {
				$providers[] = new Free_Library_Network_Search_Provider();
				return $providers;
			}
		);
	},
	30
);

// The LMS projection service is a large, hook-free boundary whose public
// methods are reached only by host LMS callers. Load it with the LMS
// integration instead of on every neutral request.
function free_library_load_lms_projection_service(): void {
	if ( ! class_exists( 'IARF_LMS_Library_Gateway' ) && ! class_exists( 'IARF_Plugin_Loader' ) ) {
		return;
	}
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-lms-projection-service.php';
}
add_action( 'plugins_loaded', 'free_library_load_lms_projection_service', 30 );

// REST API Controllers.
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-items-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-item-files-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-authors-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-people-lookup-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-speech-models-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-speech-service-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-taxonomies-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-collections-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-comments-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-moderation-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-downloads-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-upload-lms-context.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-uploads-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-reader-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-media-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-reading-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-reading-apps-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-searches-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-users-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-digest-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-localizations-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-translation-runs-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-translation-review-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-setup-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-settings-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-settings-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-catalogue-export-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-catalogue-export-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-quick-filter-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-quick-filters-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-tocs-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-navigation-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-highlights-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-issues-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-sources-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-source-proposals-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-source-checks-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-source-folders-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-source-links-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-share-links.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-share-links-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-invitations.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-invitations-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-accounts.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-account-photo.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-private-works.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-accounts-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-private-works-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-own-account-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-stored-files-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-item-details-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-doctor-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-editions-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-upload-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-storage-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-document-resource-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-sitemap-provider.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-cli.php';
}

/**
 * Main Free Library Class
 */
class Free_Library {

	/**
	 * Sole plugin instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Request-local owner of frontend registration and bootstrap state.
	 *
	 * @var Free_Library_Frontend_Assets|null
	 */
	private ?Free_Library_Frontend_Assets $frontend_assets = null;

	/**
	 * Return the request's plugin instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the existing plugin lifecycle and application callbacks.
	 */
	private function __construct() {
		// Any write to catalogue content advances the public cache generation, wherever it is made.
		add_filter( 'query', 'free_library_public_content_write_watch' );
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'wp_sitemaps_init', array( $this, 'register_sitemap_provider' ) );
		add_action( 'admin_init', array( $this, 'upgrade_check' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_scripts' ) );

		// Init Router.
		Free_Library_Router::instance();
		Free_Library_Cover_Derivatives::register_hooks();
		Free_Library_OPDS::register_hooks();
		Free_Library_Shared_Page::register_hooks();
		Free_Library_Invited_Page::register_hooks();
		Free_Library_Accounts::register_hooks();
		Free_Library_Account_Photo::register_hooks();
		Free_Library_Presented_Person::register_hooks();
		Free_Library_Reading_Sync::register_hooks();
		Free_Library_Document_Fingerprints::register_hooks();
		Free_Library_Contents_Index::register_hooks();
		Free_Library_Origins::register_hooks();
		Free_Library_Derived_Editions::register_hooks();
		Free_Library_Recording_Parts::register_hooks();
		Free_Library_Stored_Files_Look::register_hooks();
		Free_Library_Stored_Files_Deletion::register_hooks();
		Free_Library_Stored_Files_Moving::register_hooks();
		Free_Library_Copy_Into_Library::register_hooks();
		Free_Library_Periodical_Cover_Collage::register_hooks();
		Free_Library_Catalogue_Site_Text::register_hooks();
		Free_Library_Start_Page::register_hooks();
		Free_Library_Setup_Notice::register_hooks();
		Free_Library_Update_Notice::register_hooks();

		// Activation/Deactivation.
		register_activation_hook( __FILE__, array( $this, 'activate' ) );
		register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

		// Initialize other classes.
		Free_Library_Database::instance();
		Free_Library_Shortcode::instance();
		Free_Library_REST_API::instance();
		Free_Library_Privacy_Service::register_hooks();
		Free_Library_Share_Notification_Queue::register_hooks();
		// Old invitations go with the sweep that runs anyway.
		add_action( 'free_library_process_share_notifications', array( Free_Library_Invitations::class, 'purge' ) );
		Free_Library_Share_Notification_BP_Adapter::register_hooks();
		Free_Library_Durable_Job_Runner_Trigger::register_hooks();
		add_action( 'init', array( $this, 'ensure_share_notification_schedule' ) );
		Free_Library_Settings::instance();

		if ( function_exists( 'bp_is_active' ) ) {
			Free_Library_BP_Integration::instance();
		}

		// Register collection shortcode.
		add_shortcode( FREE_LIBRARY_PREFIX . '_collection', array( Free_Library_Shortcode::instance(), 'render_collection_shortcode' ) );
		add_shortcode( FREE_LIBRARY_PREFIX . '_item', array( Free_Library_Shortcode::instance(), 'render_item_shortcode' ) );

		// Cron action for asynchronous subtitle sync.
		add_action( 'free_library_sync_youtube_subtitles_action', array( $this, 'handle_subtitle_sync_cron' ), 10, 2 );

		// Daily Garbage Collection.
		add_action( 'free_library_daily_gc', array( $this, 'run_garbage_collection' ) );
		add_action( 'free_library_daily_gc', array( $this, 'sweep_source_covers' ) );
		add_action( 'free_library_daily_gc', array( $this, 'sweep_catalogue_files' ) );
		add_action( 'free_library_daily_gc', array( $this, 'sweep_temporary_previews' ) );
		add_action( 'free_library_sent_files', array( $this, 'sweep_sent_files' ) );
		add_action( 'free_library_finalize_media_deletions', array( $this, 'handle_pending_media_deletions' ) );
		add_action( 'free_library_retry_external_media_cleanup', array( $this, 'retry_external_media_cleanup' ) );
		add_action( 'free_library_refresh_google_tokens', array( $this, 'handle_google_token_refresh' ) );
	}

	/**
	 * Adapt notification scheduling to the valueless WordPress action contract.
	 *
	 * @return void
	 */
	public function ensure_share_notification_schedule(): void {
		Free_Library_Share_Notification_Queue::ensure_schedule();
	}

	/**
	 * Adapt cleanup retries without changing the service's default or raw limit.
	 *
	 * @param mixed ...$args Original zero-or-one action arguments.
	 * @return void
	 */
	public function retry_external_media_cleanup( mixed ...$args ): void {
		Free_Library_External_Media_Cleanup::process_pending( ...$args );
	}

	/**
	 * Registers the custom sitemap provider.
	 */
	public function register_sitemap_provider(): void {
		$provider = new Free_Library_Sitemap_Provider();
		wp_register_sitemap_provider( 'freelibrary', $provider );
	}

	/**
	 * Initialize the existing rewrite, localization and callback handling.
	 *
	 * @return void
	 */
	public function init(): void {
		$this->init_rewrite();

		if ( (string) get_option( 'free_library_rewrite_rules_version', '0' ) !== (string) Free_Library_Router::REWRITE_RULES_VERSION ) {
			// The language-prefixed item rules are static; flush once so an
			// upgrade registers them without an activation round trip.
			flush_rewrite_rules();
			update_option( 'free_library_rewrite_rules_version', (string) Free_Library_Router::REWRITE_RULES_VERSION );
		}

		if ( get_option( 'free_library_needs_flush' ) === 'true' ) {
			flush_rewrite_rules();
			delete_option( 'free_library_needs_flush' );
		}

		load_plugin_textdomain( 'free-library', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		$this->handle_oauth_callback();
	}

	/**
	 * Register the assets needed by the current request.
	 *
	 * @return void
	 */
	public function register_scripts(): void {
		$this->frontend_assets ??= new Free_Library_Frontend_Assets();
		$this->frontend_assets->register_scripts();
	}

	/**
	 * Prepare the application only for a route or embed that renders it.
	 *
	 * @return void
	 */
	public function enqueue_app_assets(): void {
		$this->frontend_assets ??= new Free_Library_Frontend_Assets();
		$this->frontend_assets->enqueue_app_assets();
	}

	/**
	 * Apply the existing activation and explicit installation-state rules.
	 *
	 * @return void
	 */
	public function activate(): void {
		global $wpdb;
		Free_Library_Share_Notification_BP_Adapter::install_email();
		$db_manager       = Free_Library_Database::instance();
		$lifecycle_status = Free_Library_Installation_Lifecycle::classify_activation();
		if ( in_array( $lifecycle_status, array( Free_Library_Installation_Lifecycle::STATUS_INITIALIZING, Free_Library_Installation_Lifecycle::STATUS_READY ), true ) ) {
			$bootstrap_storage = Free_Library_Installation_Lifecycle::STATUS_INITIALIZING === $lifecycle_status;
			if ( ! $bootstrap_storage ) {
				$items_table_exists = Free_Library_Installation_Lifecycle::items_table_exists( $db_manager );
				if ( false === $items_table_exists ) {
					$bootstrap_storage = Free_Library_Installation_Lifecycle::prepare_storage_recovery();
				}
			}

			if ( $bootstrap_storage ) {
				$db_manager->create_tables();
				add_option( 'free_library_host_adapter', 'none' );
				$db_manager->insert_default_terms();
				if ( Free_Library_Migration::run( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ) ) {
					update_option( 'free_library_version', FREE_LIBRARY_VERSION );
					update_option( 'free_library_localization_migration_pending', 'no' );
					Free_Library_Installation_Lifecycle::mark_ready( FREE_LIBRARY_VERSION );
				}
				free_library_schema_readiness_memo_reset();
			}
			$this->ensure_cron_schedules();
			return;
		}

		$items_table = $db_manager->get_table_name( 'items' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Activation probes the items table once without a request cache.
		$items_table_probe = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( (string) $items_table ) ) );
		$activation_probe  = get_object_vars( $wpdb );
		if ( isset( $activation_probe['last_error'] ) && '' !== (string) $activation_probe['last_error'] ) {
			// An unreadable schema is unknown, never a fresh install: creating
			// tables and seeding legacy defaults could overwrite an existing site.
			return;
		}
		$fresh_install = $items_table_probe !== $items_table;

		if ( $fresh_install ) {
			$db_manager->create_tables();
			add_option( 'free_library_host_adapter', 'none' );
			$db_manager->insert_default_terms();
			if ( Free_Library_Migration::run( Free_Library_Migration::SEED_MODE_LEGACY_OVERWRITE ) ) {
				update_option( 'free_library_version', FREE_LIBRARY_VERSION );
				update_option( 'free_library_localization_migration_pending', 'no' );
			}
			free_library_schema_readiness_memo_reset();
		} elseif ( version_compare( get_option( 'free_library_version', '0.0.0' ), '1.7.0', '<' ) ) {
			// Reactivation of an existing installation must not bypass the
			// auditable preflight/apply/verify lifecycle.
			update_option( 'free_library_localization_migration_pending', 'yes' );
		}
		add_option( 'free_library_localization_enabled', false );
		add_option( 'free_library_variant_player_enabled', false );

		// Create a page to host the library single view.
		$page_id   = get_option( 'free_library_page_id', 0 );
		$page_post = $page_id ? get_post( $page_id ) : null;
		if ( ! $page_id || ! $page_post || 'page' !== $page_post->post_type || 'publish' !== $page_post->post_status ) {
			$page_author = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			if ( $page_author < 1 && function_exists( 'get_users' ) ) {
				$administrators = get_users(
					array(
						'role'   => 'administrator',
						'number' => 1,
						'fields' => 'ID',
					)
				);
				$page_author    = isset( $administrators[0] ) ? (int) $administrators[0] : 0;
			}
			$page        = array(
				'post_title'   => __( 'Catalogue', 'free-library' ),
				'post_content' => '[' . FREE_LIBRARY_PREFIX . ']',
				'post_status'  => 'publish',
				'post_author'  => $page_author,
				'post_type'    => 'page',
			);
			$new_page_id = wp_insert_post( $page, true );
			if ( ! is_wp_error( $new_page_id ) ) {
				update_option( 'free_library_page_id', (int) $new_page_id );
			}
		}

		$this->init_rewrite();
		$this->ensure_cron_schedules();
		flush_rewrite_rules();
	}

	/**
	 * Remove the existing recurring triggers during deactivation.
	 *
	 * @param bool $everywhere Whether it is switched off for all sites of a network.
	 * @return void
	 */
	public function deactivate( $everywhere = false ): void {
		Free_Library_Cover_Derivatives::clear_scheduled_jobs();
		Free_Library_Periodical_Cover_Collage::clear_scheduled_jobs();
		wp_clear_scheduled_hook( 'free_library_daily_gc' );
		wp_clear_scheduled_hook( 'free_library_refresh_google_tokens' );
		wp_clear_scheduled_hook( 'free_library_process_share_notifications' );
		wp_clear_scheduled_hook( 'free_library_run_durable_jobs' );
		wp_clear_scheduled_hook( Free_Library_Document_Fingerprints::HOOK );
		wp_clear_scheduled_hook( Free_Library_Contents_Index::HOOK );
		wp_clear_scheduled_hook( Free_Library_Origins::HOOK );
		wp_clear_scheduled_hook( Free_Library_Stored_Files_Look::HOOK );
		wp_clear_scheduled_hook( Free_Library_Stored_Files_Deletion::HOOK );
		wp_clear_scheduled_hook( Free_Library_Stored_Files_Moving::HOOK );
		Free_Library_Sent_Files::switched_off( (bool) $everywhere );
		// The timed scans stay: each event is the setting of a source, and uninstall removes them.
		flush_rewrite_rules();
	}

	/**
	 * Restore the existing application schedules when they are absent.
	 *
	 * @return void
	 */
	public function ensure_cron_schedules(): void {
		Free_Library_Share_Notification_Queue::ensure_schedule();
		if ( ! wp_next_scheduled( 'free_library_daily_gc' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', 'free_library_daily_gc' );
		}
		if ( ! wp_next_scheduled( 'free_library_refresh_google_tokens' ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'free_library_refresh_google_tokens' );
		}
		// A retained reconciliation queue survives plugin deactivation; restore
		// its single-event trigger during activation or the next admin check.
		Free_Library_Periodical_Cover_Collage::schedule_queue_processing();
	}

	/**
	 * Refresh authorized bundled provider clients through their native APIs.
	 *
	 * @return void
	 */
	public function handle_google_token_refresh(): void {
		foreach ( array( 'Free_Library_Google_Drive_API', 'Free_Library_YouTube_API' ) as $class_name ) {
			if ( ! class_exists( $class_name ) ) {
				continue;
			}
			$api = $class_name::instance();
			if ( $api->is_authorized() ) {
				$api->refresh_access_token_if_needed();
			}
		}
	}

	/**
	 * Delegate rewrite initialization to the router.
	 *
	 * @return void
	 */
	public function init_rewrite(): void {
		Free_Library_Router::instance()->init_rewrite();
	}

	/**
	 * Handle the existing capability and nonce-bound provider callbacks.
	 *
	 * @return void
	 */
	private function handle_oauth_callback(): void {
		$settings_page = isset( $_GET['page'] )
			? sanitize_key( wp_unslash( $_GET['page'] ) )
			: '';

		if ( is_admin() && 'free-library-settings' === $settings_page ) {
			// Handle Authorization.
			if ( isset( $_GET['code'] ) ) {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die(
						esc_html__( 'You do not have permission to authorize Google services.', 'free-library' ),
						esc_html__( 'Authorization denied', 'free-library' ),
						array( 'response' => 403 )
					);
				}

				$state   = isset( $_GET['state'] )
					? sanitize_text_field( wp_unslash( $_GET['state'] ) )
					: '';
				$service = Free_Library_Google_OAuth_Credentials::validate_oauth_state( $state );
				if ( is_wp_error( $service ) ) {
					wp_die(
						esc_html( $service->get_error_message() ),
						esc_html__( 'Invalid authorization state', 'free-library' ),
						array( 'response' => 403 )
					);
				}

				$result = Free_Library_Settings_Service::complete_google_authorization(
					$service,
					sanitize_text_field( wp_unslash( $_GET['code'] ) )
				);
				$notice = 'youtube' === $service
					? ( true === $result ? 'yt_auth_success' : 'yt_auth_error' )
					: ( true === $result ? 'auth_success' : 'auth_error' );
				Free_Library_Settings::queue_admin_notice( $notice );
				wp_safe_redirect( Free_Library_Settings::frontend_url() );
				exit;
			}

			// Handle De-authorization.
			if ( isset( $_GET['deauthorize_gdrive'] ) && '1' === $_GET['deauthorize_gdrive'] ) {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( esc_html__( 'You do not have permission to disconnect Google Drive.', 'free-library' ), '', array( 'response' => 403 ) );
				}
				check_admin_referer( 'gdrive_deauthorize' );
				$result = Free_Library_Settings_Service::google_action(
					array(
						'service' => 'drive',
						'action'  => 'disconnect',
					)
				);
				Free_Library_Settings::queue_admin_notice( is_wp_error( $result ) ? 'auth_error' : 'deauth_success' );
				wp_safe_redirect( Free_Library_Settings::frontend_url() );
				exit;
			}

			if ( isset( $_GET['deauthorize_yt'] ) && '1' === $_GET['deauthorize_yt'] && class_exists( 'Free_Library_YouTube_API' ) ) {
				if ( ! current_user_can( 'manage_options' ) ) {
					wp_die( esc_html__( 'You do not have permission to disconnect YouTube.', 'free-library' ), '', array( 'response' => 403 ) );
				}
				check_admin_referer( 'yt_deauthorize' );
				$result = Free_Library_Settings_Service::google_action(
					array(
						'service' => 'youtube',
						'action'  => 'disconnect',
					)
				);
				Free_Library_Settings::queue_admin_notice( is_wp_error( $result ) ? 'yt_auth_error' : 'deauth_yt_success' );
				wp_safe_redirect( Free_Library_Settings::frontend_url() );
				exit;
			}
		}
	}

	/**
	 * Whether the legacy subtitle sync cron may process an item.
	 *
	 * LMS-owned captions belong exclusively to the publication outbox.
	 * Explicit owned projections are skipped, and incomplete markers fail
	 * closed as ambiguous. The classifier (exact kinds) decides, never a
	 * broad substring probe. Runs before any provider access so LMS items
	 * cause no token refresh or API calls.
	 *
	 * @param mixed $item_id Raw item identity normalized by the existing lookup.
	 * @return bool True when the legacy cron may proceed.
	 */
	protected function allows_legacy_subtitle_sync( mixed $item_id ): bool {
		// Free Library legacy subtitle sync ownership guard: start.
		if ( class_exists( 'Free_Library_LMS_Projection_Classifier' ) && function_exists( 'free_library_get_item_for_permissions' ) ) {
			try {
				$projection_item = free_library_get_item_for_permissions( $item_id );
				if ( $projection_item ) {
					$projection = Free_Library_LMS_Projection_Classifier::classify( $projection_item );
					if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
						return false;
					}
				}
			} catch ( Throwable $ignored ) {
				return false;
			}
		} elseif ( function_exists( 'free_library_get_lms_projection_course_id' ) ) {
			try {
				if ( (int) free_library_get_lms_projection_course_id( (int) $item_id ) > 0 ) {
					return false;
				}
			} catch ( Throwable $ignored ) {
				return false;
			}
		}
		// Free Library legacy subtitle sync ownership guard: end.
		return true;
	}

	/**
	 * Retry standalone subtitle synchronization using the existing raw cron inputs.
	 *
	 * @param mixed $item_id Raw item identity, cast only at its existing use sites.
	 * @param mixed $retry_count Existing retry observation and comparison behavior.
	 * @return void
	 */
	public function handle_subtitle_sync_cron( mixed $item_id, mixed $retry_count = 0 ): void {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( ! $this->allows_legacy_subtitle_sync( $item_id ) ) {
			return;
		}

		$youtube_api = class_exists( 'Free_Library_YouTube_API' ) ? Free_Library_YouTube_API::instance() : null;
		if ( ! $youtube_api || ! $youtube_api->is_authorized() ) {
			return;
		}

		global $wpdb;
		$db_manager     = Free_Library_Database::instance();
		$versions_table = $db_manager->get_table_name( 'item_versions' );
		$bindings_table = $db_manager->get_table_name( 'youtube_caption_bindings' );
		$columns        = $this->subtitle_sync_rows( $wpdb, 'SHOW COLUMNS FROM %i LIKE %s', array( $versions_table, 'timeline_group' ) );
		if ( is_wp_error( $columns ) ) {
			error_log( 'Free Library subtitle synchronization could not verify its source records.' );
			$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
			return;
		}
		if ( empty( $columns ) ) {
			return;
		}
		$tables = $this->subtitle_sync_rows( $wpdb, 'SHOW TABLES LIKE %s', array( $wpdb->esc_like( $bindings_table ) ) );
		if ( is_wp_error( $tables ) ) {
			error_log( 'Free Library subtitle synchronization could not verify its source records.' );
			$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
			return;
		}
		if ( empty( $tables ) ) {
			return;
		}
		$table_row = reset( $tables );
		if ( reset( $table_row ) !== $bindings_table ) {
			return;
		}
		$videos = $this->subtitle_sync_rows(
			$wpdb,
			"SELECT * FROM %i WHERE item_id = %d AND source_type = 'youtube'
             AND version_role IN ('main','dub') AND readiness_status = 'ready'
             AND source_value IS NOT NULL AND source_value NOT IN ('', '0', 'null', 'undefined')",
			array( $versions_table, (int) $item_id )
		);
		if ( is_wp_error( $videos ) ) {
			error_log( 'Free Library subtitle synchronization could not verify its source records.' );
			$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
			return;
		}
		$subtitles = $this->subtitle_sync_rows(
			$wpdb,
			"SELECT * FROM %i WHERE item_id = %d AND version_role = 'subtitle'
             AND readiness_status = 'ready' AND source_value IS NOT NULL AND source_value NOT IN ('', '0', 'null', 'undefined')
             ORDER BY is_primary DESC, date_created DESC, id DESC",
			array( $versions_table, (int) $item_id )
		);
		if ( is_wp_error( $subtitles ) ) {
			error_log( 'Free Library subtitle synchronization could not verify its source records.' );
			$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
			return;
		}
		$canonical_subtitles = array();
		$seen_subtitles      = array();
		foreach ( (array) $subtitles as $subtitle ) {
			$subtitle_timeline = $subtitle['timeline_group'];
			$logical_key       = ( $subtitle_timeline ? $subtitle_timeline : 'original' ) . '|' . free_library_normalize_language_code( $subtitle['language_code'], 'und' );
			if ( isset( $seen_subtitles[ $logical_key ] ) ) {
				continue;
			}
			$seen_subtitles[ $logical_key ] = true;
			$canonical_subtitles[]          = $subtitle;
		}
		$subtitles     = $canonical_subtitles;
		$gdrive_api    = class_exists( 'Free_Library_Google_Drive_API' ) ? Free_Library_Google_Drive_API::instance() : null;
		$local_storage = new Free_Library_Local_Storage();
		$desired       = array();
		$had_failures  = false;
		$now           = current_time( 'mysql' );

		foreach ( $videos as $video ) {
			$video_timeline = $video['timeline_group'];
			if ( ! $video_timeline ) {
				$video_timeline = 'original';
			}
			foreach ( $subtitles as $subtitle ) {
				$subtitle_timeline = $subtitle['timeline_group'];
				if ( ( $subtitle_timeline ? $subtitle_timeline : 'original' ) !== $video_timeline ) {
					continue;
				}
				$pair_key             = (int) $video['id'] . ':' . (int) $subtitle['id'];
				$desired[ $pair_key ] = true;
				$source_hash          = ! empty( $subtitle['source_hash'] ) ? $subtitle['source_hash'] : hash( 'sha256', $subtitle['source_type'] . ':' . $subtitle['source_value'] );
				$binding              = $this->subtitle_sync_binding( $wpdb, $bindings_table, (int) $video['id'], (int) $subtitle['id'] );
				if ( is_wp_error( $binding ) ) {
					error_log( 'Free Library subtitle synchronization could not verify its source records.' );
					$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
					return;
				}
				if ( $binding && 'synced' === $binding['sync_status'] && hash_equals( (string) $binding['source_hash'], (string) $source_hash ) ) {
					continue;
				}

				$resolved      = $this->resolve_subtitle_source_path( $subtitle, $local_storage, $gdrive_api );
				$subtitle_path = $resolved['path'];
				$cleanup       = $resolved['cleanup'];

				$prior_caption_id = (string) ( $binding['youtube_caption_id'] ?? '' );
				$attempts         = (int) ( $binding['attempts'] ?? 0 ) + 1;
				$base             = array(
					'item_id'                  => (int) $item_id,
					'youtube_video_version_id' => (int) $video['id'],
					'subtitle_version_id'      => (int) $subtitle['id'],
					'source_hash'              => $source_hash,
					'sync_status'              => 'processing',
					'attempts'                 => $attempts,
					'last_error'               => null,
					'date_modified'            => $now,
				);
				try {
					if ( $binding ) {
						$reserved    = $wpdb->update( $bindings_table, $base, array( 'id' => (int) $binding['id'] ) );
						$reserved_ok = $this->subtitle_sync_write_acknowledged( $reserved, $wpdb->last_error );
					} else {
						$base['date_created'] = $now;
						$reserved             = $wpdb->insert( $bindings_table, $base );
						$reserved_ok          = $this->subtitle_sync_write_acknowledged( $reserved, $wpdb->last_error );
						/**
						 * The driver's insertion identity still requires admission.
						 *
						 * @var mixed $raw_insert_id
						 */
						$raw_insert_id = $wpdb->insert_id;
						$insert_id     = $this->subtitle_sync_positive_id( $raw_insert_id );
						$reserved_ok   = $reserved_ok && null !== $insert_id;
						$binding       = array( 'id' => $insert_id );
					}
				} catch ( Throwable $error ) {
					$reserved_ok = false;
				}
				if ( ! $reserved_ok ) {
					$had_failures = true;
					if ( $cleanup ) {
						@unlink( $subtitle_path );
					}
					continue;
				}

				if ( ! $subtitle_path || ! is_readable( $subtitle_path ) ) {
					$result = new WP_Error( 'subtitle_source_unavailable', 'Canonical subtitle source is unavailable.' );
				} else {
					$result = $youtube_api->upload_subtitle_track(
						$video['source_value'],
						$subtitle_path,
						free_library_get_youtube_language_code( $subtitle['language_code'] ),
						'',
						false
					);
				}
				if ( $cleanup ) {
					@unlink( $subtitle_path );
				}

				if ( is_wp_error( $result ) ) {
					$had_failures = true;
					$wpdb->update(
						$bindings_table,
						array(
							'sync_status'   => $retry_count >= 4 ? 'failed' : 'pending',
							'last_error'    => $result->get_error_message(),
							'date_modified' => current_time( 'mysql' ),
						),
						array( 'id' => (int) $binding['id'] )
					);
				} else {
					try {
						$saved_binding = $wpdb->update(
							$bindings_table,
							array(
								'youtube_caption_id' => sanitize_text_field( $result ),
								'sync_status'        => 'synced',
								'last_error'         => null,
								'last_synced_at'     => current_time( 'mysql' ),
								'date_modified'      => current_time( 'mysql' ),
							),
							array( 'id' => (int) $binding['id'] )
						);
						$published     = $this->subtitle_sync_write_acknowledged( $saved_binding, $wpdb->last_error );
					} catch ( Throwable $error ) {
						$published = false;
					}
					if ( ! $published ) {
						$had_failures = true;
						continue;
					}
					// The new provider ID must be durable before its tracked
					// predecessor can be removed. Never touch an unbound/manual
					// YouTube caption.
					if ( $prior_caption_id && $prior_caption_id !== (string) $result ) {
						$cleanup_result = $youtube_api->delete_subtitle_track_by_id( $prior_caption_id );
						if ( is_wp_error( $cleanup_result ) ) {
							error_log( 'Free Library old managed caption cleanup failed: ' . $cleanup_result->get_error_message() );
						}
					}
				}
			}
		}

		if ( $had_failures ) {
			$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
			return;
		}
		// Remove only tracks that have an explicit host binding. Tracks created
		// manually or by another service are never enumerated or reconciled.
		$video_ids    = array_map( 'intval', wp_list_pluck( $videos, 'id' ) );
		$binding_sql  = 'SELECT * FROM %i WHERE item_id = %d';
		$binding_args = array( $bindings_table, (int) $item_id );
		if ( ! empty( $video_ids ) ) {
			$binding_sql .= ' OR youtube_video_version_id IN (' . implode( ',', array_fill( 0, count( $video_ids ), '%d' ) ) . ')';
			$binding_args = array_merge( $binding_args, $video_ids );
		}
		$bound = $this->subtitle_sync_rows( $wpdb, $binding_sql, $binding_args );
		if ( is_wp_error( $bound ) ) {
			error_log( 'Free Library subtitle synchronization could not verify its source records.' );
			$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
			return;
		}
		foreach ( $bound as $binding ) {
			$key = (int) $binding['youtube_video_version_id'] . ':' . (int) $binding['subtitle_version_id'];
			if ( ! in_array( $binding['sync_status'], array( 'pending_delete', 'delete_failed' ), true ) && isset( $desired[ $key ] ) ) {
				continue;
			}
			$deleted = empty( $binding['youtube_caption_id'] ) ? true : $youtube_api->delete_subtitle_track_by_id( $binding['youtube_caption_id'] );
			if ( is_wp_error( $deleted ) ) {
				$had_failures = true;
				$wpdb->update(
					$bindings_table,
					array(
						'item_id'       => (int) $item_id,
						'sync_status'   => $retry_count >= 4 ? 'delete_failed' : 'pending_delete',
						'attempts'      => (int) ( $binding['attempts'] ?? 0 ) + 1,
						'last_error'    => $deleted->get_error_message(),
						'date_modified' => current_time( 'mysql' ),
					),
					array( 'id' => (int) $binding['id'] )
				);
			} else {
				$wpdb->delete( $bindings_table, array( 'id' => (int) $binding['id'] ) );
			}
		}

		if ( $had_failures ) {
			$this->schedule_subtitle_sync_retry( $item_id, $retry_count );
		}
	}

	/**
	 * Resolve one subtitle version's readable source and temp-file ownership.
	 *
	 * The canonical reader wins: it verifies the protected local copy by hash
	 * and falls back to only the exact Drive archive recorded on that version.
	 * Legacy raw sources are read only when the canonical source is genuinely
	 * unavailable, so a failed verifiable identity never pushes unverified
	 * bytes to YouTube. A failed temporary write never leaves a readable path.
	 *
	 * @param array<string,mixed>       $subtitle Subtitle version row.
	 * @param Free_Library_Local_Storage $local_storage Local storage boundary.
	 * @param mixed                     $gdrive_api Optional Google Drive client.
	 * @return array{path:string|null,cleanup:bool}
	 */
	private function resolve_subtitle_source_path( array $subtitle, Free_Library_Local_Storage $local_storage, mixed $gdrive_api ): array {
		$subtitle_path     = null;
		$cleanup           = false;
		$helper_error_code = '';
		if ( class_exists( 'Free_Library_Media_Service' ) ) {
			try {
				/**
				 * Byte observations require admission before temporary writes.
				 *
				 * @var mixed $canonical_bytes
				 */
				$canonical_bytes = ( new Free_Library_Media_Service() )->read_canonical_subtitle_contents( (object) $subtitle );
			} catch ( Throwable $error ) {
				$canonical_bytes = new WP_Error( 'subtitle_source_unavailable', 'Canonical subtitle source is unavailable.' );
			}
			if ( ! is_wp_error( $canonical_bytes ) && is_string( $canonical_bytes ) && '' !== $canonical_bytes ) {
				$subtitle_path = Free_Library_Files::temporary( 'subtitle.vtt' );
				if ( $subtitle_path && true === Free_Library_Files::write_exact( $subtitle_path, $canonical_bytes ) ) {
					$cleanup = true;
				} else {
					if ( $subtitle_path ) {
						@unlink( $subtitle_path );
					}
					$subtitle_path = null;
				}
			} else {
				$helper_error_code = is_wp_error( $canonical_bytes ) ? (string) $canonical_bytes->get_error_code() : 'subtitle_source_unavailable';
			}
		}
		$legacy_local_allowed = '' === $helper_error_code || 'subtitle_canonical_unavailable' === $helper_error_code;
		$source_type          = $subtitle['source_type'] ?? null;
		$source_value         = $subtitle['source_value'] ?? null;
		if ( null === $subtitle_path && $legacy_local_allowed && 'local_file' === $source_type ) {
			$subtitle_path = $local_storage->get_path( $source_value );
		} elseif ( null === $subtitle_path && $legacy_local_allowed && 'media_library_id' === $source_type ) {
			$subtitle_path = get_attached_file( (int) $source_value );
		} elseif ( null === $subtitle_path && $legacy_local_allowed && 'google_drive' === $source_type && $gdrive_api && $gdrive_api->is_authorized() ) {
			$content = $gdrive_api->download_file_content( $source_value );
			if ( ! is_wp_error( $content ) && is_string( $content ) ) {
				$subtitle_path = Free_Library_Files::temporary( 'subtitle.vtt' );
				if ( $subtitle_path && true === Free_Library_Files::write_exact( $subtitle_path, $content ) ) {
					$cleanup = true;
				} else {
					if ( $subtitle_path ) {
						@unlink( $subtitle_path );
					}
					$subtitle_path = null;
				}
			}
		}
		return array(
			'path'    => $subtitle_path,
			'cleanup' => $cleanup,
		);
	}

	/**
	 * Retry caption reconciliation using its existing finite backoff.
	 *
	 * @param mixed $item_id Existing scheduled item selector.
	 * @param mixed $retry_count Existing retry argument.
	 * @return void
	 */
	private function schedule_subtitle_sync_retry( mixed $item_id, mixed $retry_count ): void {
		$retry_intervals = array( 30, 120, 600, 1800, 7200 );
		if ( $retry_count < count( $retry_intervals ) ) {
			free_library_schedule_subtitle_sync( (int) $item_id, $retry_count + 1, $retry_intervals[ $retry_count ] );
		} else {
			error_log( "Free Library: YouTube caption fan-out for item {$item_id} has dead-lettered bindings." );
		}
	}

	/**
	 * Observe one operation-owned read before another query can clear diagnostics.
	 *
	 * @param mixed        $db Native database observation boundary.
	 * @param string       $sql Caller-owned fixed SQL and finite placeholders.
	 * @param array<mixed> $args Bound identifiers and values.
	 * @return array<array<mixed>>|WP_Error
	 */
	private function subtitle_sync_rows( mixed $db, string $sql, array $args ): array|WP_Error {
		try {
			/**
			 * Native preparation may refuse the query.
			 *
			 * @var mixed $prepared
			 */
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Private callers supply fixed SQL and a finite literal-generated placeholder list; every identifier/value is bound.
			$prepared = $db->prepare( $sql, ...$args );
			if ( ! is_string( $prepared ) || '' === trim( $prepared ) ) {
				return new WP_Error( 'subtitle_sync_read_failed', 'Subtitle synchronization could not verify its source records.' );
			}
			/**
			 * Preserve the native result until admission.
			 *
			 * @var mixed $rows
			 */
			$rows       = $db->get_results( $prepared, ARRAY_A );
			$diagnostic = $db->last_error;
			if ( '' !== $diagnostic || ! is_array( $rows ) ) {
				return new WP_Error( 'subtitle_sync_read_failed', 'Subtitle synchronization could not verify its source records.' );
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || array() === $row ) {
					return new WP_Error( 'subtitle_sync_read_failed', 'Subtitle synchronization could not verify its source records.' );
				}
			}
			return $rows;
		} catch ( Throwable $error ) {
			return new WP_Error( 'subtitle_sync_read_failed', 'Subtitle synchronization could not verify its source records.' );
		}
	}

	/**
	 * Admit only an unambiguous binding for the exact requested pair.
	 *
	 * @param mixed  $db Native database boundary.
	 * @param string $table Binding table identifier.
	 * @param int    $video_id Exact video selector.
	 * @param int    $subtitle_id Exact subtitle selector.
	 * @return array<mixed>|null|WP_Error
	 */
	private function subtitle_sync_binding( mixed $db, string $table, int $video_id, int $subtitle_id ): array|null|WP_Error {
		if ( $video_id < 1 || $subtitle_id < 1 ) {
			return new WP_Error( 'subtitle_sync_read_failed', 'Subtitle synchronization could not verify its source records.' );
		}
		$rows = $this->subtitle_sync_rows( $db, 'SELECT * FROM %i WHERE youtube_video_version_id = %d AND subtitle_version_id = %d LIMIT 2', array( $table, $video_id, $subtitle_id ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( array() === $rows ) {
			return null;
		}
		if ( 1 !== count( $rows ) ) {
			return new WP_Error( 'subtitle_sync_read_failed', 'Subtitle synchronization could not verify its source records.' );
		}
		$row = reset( $rows );
		if ( null === $this->subtitle_sync_positive_id( $row['id'] ?? null )
			|| $video_id !== $this->subtitle_sync_positive_id( $row['youtube_video_version_id'] ?? null )
			|| $subtitle_id !== $this->subtitle_sync_positive_id( $row['subtitle_version_id'] ?? null ) ) {
			return new WP_Error( 'subtitle_sync_read_failed', 'Subtitle synchronization could not verify its source records.' );
		}
		return $row;
	}

	/**
	 * Admit a positive native acknowledgement with exact clean diagnostics.
	 *
	 * @param mixed $ack Native write result.
	 * @param mixed $diagnostic Immediate native diagnostic.
	 * @return bool
	 */
	private function subtitle_sync_write_acknowledged( mixed $ack, mixed $diagnostic ): bool {
		return is_int( $ack ) && $ack > 0 && '' === $diagnostic;
	}

	/**
	 * Admit native positive integer identities without overflow or coercion.
	 *
	 * @param mixed $value Native identity cell.
	 * @return int|null
	 */
	private function subtitle_sync_positive_id( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[0-9]+$/', $value ) ) {
			return null;
		}
		$value   = ltrim( $value, '0' );
		$maximum = (string) PHP_INT_MAX;
		if ( '' === $value || strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}
		return (int) $value;
	}
	/**
	 * Remove covers of source files that no analysis names any more (ADR-0186).
	 *
	 * @return void
	 */
	public function sweep_source_covers(): void {
		global $wpdb;
		( new Free_Library_Source_Cover_Store( $wpdb->prefix ) )->sweep( $wpdb );
	}

	/**
	 * Delete uploaded catalogue files that nobody went on with, or whose import has finished or is gone.
	 *
	 * @return void
	 */
	public function sweep_catalogue_files(): void {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-catalogue-import-service.php';
		( new Free_Library_Catalogue_Import_Service() )->sweep();
		$this->sweep_sent_files();
		( new Free_Library_Source_Service() )->sweep_uploaded();
	}

	/**
	 * Delete what is left of files that agents began to send, once their addresses are over (ADR-0232).
	 *
	 * @return void
	 */
	public function sweep_sent_files(): void {
		( new Free_Library_Sent_Files() )->sweep();
	}

	/**
	 * Delete the covers and page previews offered during an upload that nobody chose.
	 *
	 * @return void
	 */
	public function sweep_temporary_previews(): void {
		global $wpdb;
		if ( ! ( new Free_Library_Local_Storage() )->sweep_temp_dir( $wpdb ) ) {
			error_log( 'Free Library could not check which temporary previews are in use, so none was deleted.' );
		}
	}

	/**
	 * Process staged media using the existing reference and claim guards.
	 *
	 * @return void
	 */
	public function run_garbage_collection(): void {
		global $wpdb;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		// Existing installations may still be waiting for the controlled 1.7
		// migration. Do not query or delete staged rows until ownership is
		// represented explicitly by provider_managed.
		$columns = $this->subtitle_sync_rows( $wpdb, 'SHOW COLUMNS FROM %i LIKE %s', array( $versions_table, 'provider_managed' ) );
		if ( is_wp_error( $columns ) ) {
			error_log( 'Free Library garbage collection could not verify its source records.' );
			return;
		}
		if ( empty( $columns ) ) {
			return;
		}

		// Deferred provider objects are journalled before canonical references
		// move. Daily GC is a safety net if the focused single-event retry was
		// lost or disabled; the cleanup service re-audits every reference.
		$external_cleanup = Free_Library_External_Media_Cleanup::process_pending();
		if ( ! empty( $external_cleanup['failed'] ) ) {
			error_log( 'Free Library external media cleanup remains deferred.' );
		}

		// Pending deletions are retryable immediately. Unclaimed uploads retain
		// the existing 24-hour recovery window before being tombstoned. The
		// cutoff is computed with the writer's site-local clock instead of the
		// database session timezone, and rows are read in bounded id-ordered
		// batches so a long-lived LMS-held population cannot grow one query.
		$media_guard = class_exists( 'Free_Library_Media_Service' ) ? new Free_Library_Media_Service() : null;
		if ( ! $media_guard ) {
			return;
		}
		$staging_cutoff = wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		if ( ! is_string( $staging_cutoff ) || '' === $staging_cutoff ) {
			error_log( 'Free Library garbage collection could not verify its source records.' );
			return;
		}
		$staging_batch_size = 100;
		$staging_last_id    = 0;
		while ( true ) {
			try {
				/**
				 * Native preparation requires admission.
				 *
				 * @var mixed $prepared
				 */
				$prepared = $wpdb->prepare(
					"SELECT id, source_type, source_value, provider_managed, source_metadata, readiness_status
                FROM %i WHERE item_id = 0 AND id > %d
                AND (readiness_status = 'pending_delete' OR date_created < %s)
                ORDER BY id ASC LIMIT %d",
					$versions_table,
					$staging_last_id,
					$staging_cutoff,
					$staging_batch_size
				);
				if ( ! is_string( $prepared ) || '' === trim( $prepared ) ) {
					error_log( 'Free Library garbage collection could not verify its source records.' );
					return;
				}
				/**
				 * Native OBJECT rows remain untrusted until admission.
				 *
				 * @var mixed $orphans
				 */
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed literal SQL is prepared and admitted immediately above; only the table identifier and bounded values are bound.
				$orphans    = $wpdb->get_results( $prepared );
				$diagnostic = $wpdb->last_error;
				if ( '' !== $diagnostic || ! is_array( $orphans ) ) {
					error_log( 'Free Library garbage collection could not verify its source records.' );
					return;
				}
				foreach ( $orphans as $orphan ) {
					if ( ! is_object( $orphan ) || ! isset( $orphan->id ) || (int) $orphan->id <= $staging_last_id ) {
						error_log( 'Free Library garbage collection could not verify its source records.' );
						return;
					}
				}
			} catch ( Throwable $error ) {
				error_log( 'Free Library garbage collection could not verify its source records.' );
				return;
			}

			if ( empty( $orphans ) ) {
				return;
			}

			foreach ( $orphans as $orphan ) {
				$staging_last_id = (int) $orphan->id;
				if ( Free_Library_Media_Service::DELETE_PENDING_STATUS === (string) ( $orphan->readiness_status ?? '' ) ) {
					$cleanup = $media_guard->finalize_pending_deletions( array( (int) $orphan->id ) );
					if ( is_wp_error( $cleanup ) ) {
						error_log( 'Free Library garbage-collection cleanup deferred: ' . $cleanup->get_error_message() );
					}
					continue;
				}
				// item_id=0 means the asset is not attached to a standalone Library
				// item. It does not mean it is unowned: LMS working tracks and
				// immutable published revisions hold durable cross-repository refs.
				/**
				 * Only an exact allow may authorize destructive work.
				 *
				 * @var mixed $deletable
				 */
				$deletable = $media_guard->assert_versions_deletable( array( (int) $orphan->id ) );
				if ( is_wp_error( $deletable ) || true !== $deletable ) {
					continue;
				}
				// A claim alone is not permanent ownership. Keep it briefly so a
				// client can retry an interrupted LMS save; after the bounded
				// recovery window, only an actual working/published reference can
				// protect the provider asset from collection.
				if ( $this->has_recoverable_lms_upload_claim( $orphan->source_metadata ?? '' ) ) {
					continue;
				}
				$deleted = $media_guard->delete_versions( array( (int) $orphan->id ), 0 );
				if ( is_wp_error( $deleted ) ) {
					error_log( 'Free Library orphan cleanup deferred: ' . $deleted->get_error_message() );
				}
			}

			if ( count( $orphans ) < $staging_batch_size ) {
				return;
			}
		}
	}

	/**
	 * Retry the existing pending media-deletion workflow.
	 *
	 * @return void
	 */
	public function handle_pending_media_deletions(): void {
		$result = ( new Free_Library_Media_Service() )->finalize_pending_deletions();
		if ( is_wp_error( $result ) ) {
			error_log( 'Free Library scheduled media cleanup deferred: ' . $result->get_error_message() );
		}
	}

	/**
	 * Retain a valid exact LMS entity claim for its bounded retry grace period.
	 *
	 * @param mixed $raw_metadata Raw row metadata admitted by the existing parser.
	 * @return bool
	 */
	private function has_recoverable_lms_upload_claim( mixed $raw_metadata ): bool {
		$metadata           = is_array( $raw_metadata ) ? $raw_metadata : json_decode( (string) $raw_metadata, true );
		$claim              = is_array( $metadata ) ? (array) ( $metadata['lms_upload_claim'] ?? array() ) : array();
		$normalize_claim_id = static function ( mixed $value ): int {
			if ( is_int( $value ) ) {
				return $value > 0 ? $value : 0;
			}
			if ( ! is_string( $value ) || ! preg_match( '/^[0-9]+$/', $value ) ) {
				return 0;
			}
			$value = ltrim( $value, '0' );
			if ( '' === $value ) {
				return 0;
			}
			$maximum = (string) PHP_INT_MAX;
			if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
				return 0;
			}
			return (int) $value;
		};
		$course_id          = $normalize_claim_id( $claim['course_id'] ?? 0 );
		$entity_id          = $normalize_claim_id( $claim['entity_id'] ?? 0 );
		$entity_type_raw    = $claim['entity_type'] ?? '';
		$entity_type        = is_scalar( $entity_type_raw ) ? sanitize_key( $entity_type_raw ) : '';
		$claimed_at_value   = $claim['claimed_at_gmt'] ?? '';
		$claimed_at_raw     = is_scalar( $claimed_at_value ) ? trim( (string) $claimed_at_value ) : '';
		$claimed_at         = '' !== $claimed_at_raw ? strtotime( $claimed_at_raw . ' UTC' ) : false;
		$claim_age          = $claimed_at ? time() - $claimed_at : -1;
		if ( $course_id < 1 || $entity_id < 1 || ! $claimed_at
			|| $claim_age < 0 || $claim_age > 7 * DAY_IN_SECONDS
			|| ! in_array( $entity_type, array( 'course', 'syllabus', 'attachment' ), true ) ) {
			return false;
		}

		$adapter_claim = array(
			'course_id'   => $course_id,
			'entity_id'   => $entity_id,
			'entity_type' => $entity_type,
		);
		if ( ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return true;
		}
		try {
			/**
			 * Authority observations remain uncertain until exact envelope admission.
			 *
			 * @var mixed $result
			 */
			$result = Free_Library_LMS_Authoring_Adapter::validate_recoverable_upload_claim( $adapter_claim );
		} catch ( Throwable $error ) {
			return true;
		}
		if ( ! is_array( $result ) ) {
			return true;
		}
		$expected_keys = array( 'decision', 'reason', 'contract_version', 'course_id', 'entity_id', 'entity_type', 'source' );
		$actual_keys   = array_keys( $result );
		sort( $actual_keys );
		$sorted_expected_keys = $expected_keys;
		sort( $sorted_expected_keys );
		if ( $actual_keys !== $sorted_expected_keys
			|| 1 !== ( $result['contract_version'] ?? 0 )
			|| ! in_array( $result['source'] ?? null, array( 'gateway', 'legacy', 'none' ), true )
			|| ! is_int( $result['course_id'] ?? null )
			|| ! is_int( $result['entity_id'] ?? null )
			|| ! is_string( $result['entity_type'] ?? null )
			|| $result['course_id'] !== $course_id
			|| $result['entity_id'] !== $entity_id
			|| $result['entity_type'] !== $entity_type ) {
			return true;
		}

		if ( 'valid' === $result['decision'] && 'claim_linked' === $result['reason'] ) {
			return true;
		}
		if ( 'invalid' === $result['decision'] && in_array( $result['reason'], array( 'invalid_claim', 'claim_unlinked' ), true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Take the upgrade lock exclusively, or take over its exact stale value.
	 *
	 * One INSERT IGNORE is the exclusion: only the request that creates the
	 * row owns it. add_option() is not exclusive, because it can update an
	 * existing row and its notoptions cache can mislead it.
	 *
	 * @param string $upgrade_lock Option name.
	 * @param string $lock_value   New lock value.
	 * @return bool Whether this request owns the lock.
	 */
	private function acquire_upgrade_lock( $upgrade_lock, $lock_value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One atomic creation of the upgrade lock row in the options table.
		$acquired = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $upgrade_lock, $lock_value ) );
		if ( 1 !== (int) $acquired ) {
			$locked_at = (string) get_option( $upgrade_lock, '' );
			if ( ! ctype_digit( $locked_at ) || (int) $locked_at > time() - 5 * MINUTE_IN_SECONDS ) {
				return false;
			}
			// Take over only the exact stale value: delete-then-add would let
			// two requests both believe they own the migration.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One conditional takeover of a stale activation lock.
			$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $lock_value, $upgrade_lock, $locked_at ) );
			if ( 1 !== (int) $taken ) {
				return false;
			}
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $upgrade_lock, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return true;
	}

	/**
	 * Apply the existing version and controlled-migration admission rules.
	 *
	 * @return void
	 */
	public function upgrade_check(): void {
		$this->ensure_cron_schedules();
		$stored_version = get_option( 'free_library_version', '0.0.0' );
		// The 1.7 schema and reconciliation are a controlled deployment step.
		// Existing sites remain on their stored version until the explicit CLI
		// apply command runs; no DDL/backfill occurs on an admin request.
		if ( version_compare( $stored_version, '1.7.0', '<' ) ) {
			update_option( 'free_library_localization_migration_pending', 'yes' );
			add_option( 'free_library_localization_enabled', false );
			add_option( 'free_library_variant_player_enabled', false );
			return;
		}
		if ( ! version_compare( $stored_version, FREE_LIBRARY_VERSION, '<' ) ) {
			return;
		}
		// A failed attempt backs off briefly, and one request at a time owns the
		// migration lock, so concurrent admin requests cannot all run DDL.
		if ( (int) get_option( 'free_library_upgrade_retry_after', 0 ) > time() ) {
			return;
		}
		$upgrade_lock = 'free_library_upgrade_lock';
		$lock_value   = (string) time();
		if ( ! $this->acquire_upgrade_lock( $upgrade_lock, $lock_value ) ) {
			return;
		}
		try {
			// Run core migration logic (DB schema, types).
			if ( ! Free_Library_Migration::run() ) {
				// The shared-access DDL is safe to retry. Leave the version
				// untouched so a later upgrade request can complete it.
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the controlled migration did not complete; retrying after a short backoff.' );
				return;
			}
			free_library_schema_readiness_memo_reset();
			Free_Library_Share_Notification_BP_Adapter::install_email();

			if ( version_compare( $stored_version, '1.7.178', '<' ) ) {
				if ( ! Free_Library_Privacy_Service::retire_reader_depth_meta() ) {
					// Stored values remain; retry on the next upgrade request.
					update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
					error_log( 'Free Library upgrade: the contents-depth retirement did not complete; retrying after a short backoff.' );
					return;
				}
			}
			if ( version_compare( $stored_version, '1.7.13', '<' ) ) {
				update_option( 'free_library_needs_flush', 'true' );
			}
			// 1.7.188 adds the reading-app feed's and position sync's addresses.
			// The version advances only once the flush is sure to follow, for
			// this and any earlier step, or the addresses would stay unknown.
			if ( version_compare( $stored_version, '1.7.188', '<' ) && ! $this->request_rewrite_flush() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the rewrite flush could not be noted; retrying after a short backoff.' );
				return;
			}
			// 1.7.192 adds the tables of the file list, and dbDelta() does not say
			// when one could not be made.
			if ( version_compare( $stored_version, '1.7.192', '<' ) && ! Free_Library_Stored_Files_Table::exist() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the tables of the file list are missing; retrying after a short backoff.' );
				return;
			}
			// The list of authors joins the index of contents entries.
			if ( ! Free_Library_Contents_Index::exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the table of contents entries is missing; retrying after a short backoff.' );
				return;
			}
			// What editors say about contents entries is kept there.
			if ( ! Free_Library_Contributions::exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the table of facts about contents entries is missing; retrying after a short backoff.' );
				return;
			}
			// New files are recorded there from now on.
			if ( ! Free_Library_Origins::exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the table of file origins is missing; retrying after a short backoff.' );
				return;
			}
			// Editions made by machine cannot be taken in without their record.
			if ( ! Free_Library_Derived_Editions::exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the table of derived editions is missing; retrying after a short backoff.' );
				return;
			}
			// An audiobook of several files is played in the order kept there.
			if ( ! Free_Library_Recording_Parts::exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the table of recording parts is missing; retrying after a short backoff.' );
				return;
			}
			// 1.7.206 adds the type of a recorded book. Whoever deletes it later is not given it again.
			if ( version_compare( $stored_version, '1.7.206', '<' ) && ! Free_Library_Database::instance()->insert_default_terms( 'audiobook' ) ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the type of audiobooks could not be added; retrying after a short backoff.' );
				return;
			}
			// People are saved with a certainty, identifiers and former addresses.
			if ( ! Free_Library_Author_Identifiers::exists() || ! Free_Library_Author_Addresses::exists() || ! Free_Library_People_Lookup_Store::exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the tables of people are incomplete; retrying after a short backoff.' );
				return;
			}
			// An agent's checks of what scans found are kept there.
			$checks = Free_Library_Source_Composition::checks();
			if ( null === $checks || ! $checks->tables_exist() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the tables of check runs are missing; retrying after a short backoff.' );
				return;
			}
			if ( ! Free_Library_Database::instance()->share_links_table_exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the table of share links is missing; retrying after a short backoff.' );
				return;
			}
			if ( ! Free_Library_Database::instance()->invitations_table_exists() ) {
				update_option( 'free_library_upgrade_retry_after', time() + 5 * MINUTE_IN_SECONDS, false );
				error_log( 'Free Library upgrade: the table of invitations is missing; retrying after a short backoff.' );
				return;
			}
			// Files that are there already are looked up in the background, also
			// those that could not be found before.
			delete_option( Free_Library_Origins::UNANSWERED );
			Free_Library_Origins::schedule();
			// Lists published before this version have no index rows yet, and one
			// that could not be read before may be readable now.
			delete_option( Free_Library_Contents_Index::UNREADABLE );
			Free_Library_Contents_Index::schedule();
			// Update the stored version to the current version.
			update_option( 'free_library_version', FREE_LIBRARY_VERSION );
			delete_option( 'free_library_upgrade_retry_after' );
		} finally {
			delete_option( $upgrade_lock );
		}
	}

	/**
	 * Run the pending upgrade now and say what came of it.
	 *
	 * @return string current, newer, controlled, unrecorded, upgraded, busy or failed.
	 */
	public function upgrade_now(): string {
		$stored_version = (string) get_option( 'free_library_version', '' );
		// Activation records the version; without one there is nothing to upgrade from.
		if ( '' === $stored_version ) {
			return 'unrecorded';
		}
		if ( version_compare( $stored_version, FREE_LIBRARY_VERSION, '=' ) ) {
			// Verifying the controlled migration records the version first and clears this last.
			return 'yes' === get_option( 'free_library_localization_migration_pending' ) ? 'unverified' : 'current';
		}
		if ( version_compare( $stored_version, FREE_LIBRARY_VERSION, '>' ) ) {
			return 'newer';
		}
		if ( version_compare( $stored_version, '1.7.0', '<' ) ) {
			// Only notes that the controlled migration is pending.
			$this->upgrade_check();
			return 'controlled';
		}
		// Somebody asked for it now, so an earlier failure's back-off does not apply.
		delete_option( 'free_library_upgrade_retry_after' );
		$this->upgrade_check();
		$upgrade_lock = 'free_library_upgrade_lock';
		// Another process may have written these since this one first read them.
		wp_cache_delete( 'free_library_version', 'options' );
		wp_cache_delete( $upgrade_lock, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$now = (string) get_option( 'free_library_version', '' );
		if ( version_compare( $now, FREE_LIBRARY_VERSION, '=' ) ) {
			return 'upgraded';
		}
		// The other process may run a newer plugin than this one.
		if ( version_compare( $now, FREE_LIBRARY_VERSION, '>' ) ) {
			return 'newer';
		}
		return false === get_option( $upgrade_lock ) ? 'failed' : 'busy';
	}

	/**
	 * Note that the rewrite rules are to be flushed by the next `init`.
	 *
	 * @return bool Whether the note is stored.
	 */
	private function request_rewrite_flush(): bool {
		update_option( 'free_library_needs_flush', 'true' );
		// update_option() also answers false when the value is there already.
		return 'true' === get_option( 'free_library_needs_flush' );
	}
}

// Instantiate the plugin.
Free_Library::instance();

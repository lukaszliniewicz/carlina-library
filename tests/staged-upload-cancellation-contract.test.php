<?php

declare(strict_types=1);

function staged_cancel_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$root = dirname( __DIR__ );
$controller = file_get_contents( $root . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' );
$media_service = file_get_contents( $root . '/free-library/includes/services/class-free-library-media-service.php' );

staged_cancel_assert( false !== strpos( $controller, "/staged-file/(?P<id>" ), 'Uploads must register a path-parameter staged-file cancellation route.' );
staged_cancel_assert( false !== strpos( $controller, "'methods'             => WP_REST_Server::DELETABLE" ) && false !== strpos( $controller, "'callback'            => array( \$this, 'cancel_staged_file' )" ), 'The staged-file route must be authenticated DELETE handled by cancel_staged_file.' );
staged_cancel_assert( false !== strpos( $controller, 'public function cancel_staged_file' ) && false !== strpos( $controller, 'cancel_staged_upload(' ), 'The REST handler must delegate cancellation to the durable media-service lifecycle.' );
staged_cancel_assert( false !== strpos( $controller, "'deleted' => true" ) && false !== strpos( $controller, "'file_id' => \$version_id" ), 'The cancellation response must retain the {deleted, file_id} contract.' );

staged_cancel_assert( false !== strpos( $media_service, 'public function cancel_staged_upload' ), 'Media service must expose staged cancellation.' );
staged_cancel_assert( false !== strpos( $media_service, 'WHERE id = %d FOR UPDATE' ), 'Staged cancellation must lock the exact version row.' );
staged_cancel_assert( false !== strpos( $media_service, '0 !== (int) $version->item_id' ), 'Staged cancellation must reject attached versions.' );
staged_cancel_assert( false !== strpos( $media_service, 'staged_version_referenced' ) && false !== strpos( $media_service, 'WHERE source_version_id = %d FOR UPDATE' ), 'Staged cancellation must reject surviving Library references instead of transferring provider ownership.' );
staged_cancel_assert( false !== strpos( $media_service, 'rest_forbidden_staged_version' ), 'Staged cancellation must enforce author ownership.' );
// Managed-source admission is behavioral coverage in media-deletion-lifecycle.test.php.
staged_cancel_assert( 1 === preg_match( '/delete_versions\s*\(\s*(?:\[\s*\$version_id\s*\]|array\s*\(\s*\$version_id\s*\))\s*,\s*0\s*,\s*true\s*\)/', $media_service ), 'Staged cancellation must reuse the durable deletion/tombstone mechanism with item_id=0.' );
staged_cancel_assert( false !== strpos( $controller, "'staged_preview_path'" ), 'Auto-selected temp covers must be attributed to the staged version for cancellation cleanup.' );
staged_cancel_assert( false !== strpos( $media_service, 'preflight_finalizer_references' ) && false !== strpos( $media_service, 'reference_write_coordination_required' ), 'Staged cancellation keeps the finalizer coordination deferral as durable cleanup intent.' );
staged_cancel_assert( false === strpos( $media_service, 'delete_cancelled_staged_preview' ) && false === strpos( $media_service, 'delete_managed_provider_asset' ), 'The finalizer has no physical provider or staged-preview deletion helper.' );

fwrite( STDOUT, "Staged upload cancellation contract tests passed.\n" );

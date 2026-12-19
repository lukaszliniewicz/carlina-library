<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

/**
 * Fail when a retired producer remains present.
 *
 * @param bool $condition Contract result.
 * @return void
 * @throws RuntimeException When the retired producer contract fails.
 */
function aux_assert( $condition ) {
	if ( ! $condition ) {
		throw new RuntimeException( 'Retired auxiliary upload absence contract failed.' );
	}
}

$controller = 'Free_Library_REST_Uploads_Controller';
aux_assert( class_exists( $controller ) );
foreach ( array( 'upload_cover_to_gdrive', 'upload_wp_attachment_to_gdrive_cover', 'check_asset_upload_permissions' ) as $retired_method ) {
	aux_assert( ! method_exists( $controller, $retired_method ) );
}

$helpers_path   = dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
$helpers_source = '';
foreach ( new SplFileObject( $helpers_path ) as $line ) {
	$helpers_source .= $line;
}
aux_assert( '' !== $helpers_source );
aux_assert( 0 === preg_match( '/\bfunction\s+free_library_upload_wp_attachment_to_gdrive\s*\(/', $helpers_source ) );

echo "Retired auxiliary upload producer absence passed.\n";

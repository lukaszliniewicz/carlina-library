<?php
/**
 * Delegated result credential projection contracts.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.Files.FileName -- This assigned contract test keeps its repository-defined .test.php filename.
define( 'ABSPATH', __DIR__ . '/' );

/**
 * Supply a canonical subpath fixture origin.
 *
 * @param string $path REST-relative path.
 * @return string
 */
function rest_url( $path ): string {
	return 'https://library.example.test/cms/wp-json/' . $path;
}

/**
 * Supply a deterministic URL parser for this isolated WordPress fixture.
 *
 * @param string $url Candidate URL.
 * @return array<string,mixed>|false
 */
function wp_parse_url( $url ): array|false {
	return parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This isolated WordPress shim delegates to PHP's native URL parser.
}

/**
 * Supply the WordPress JSON encoder for this isolated fixture.
 *
 * @param mixed $value Value to encode.
 * @return string|false
 */
function wp_json_encode( $value ): string|false {
	return json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This isolated WordPress shim delegates to PHP's native encoder.
}

/**
 * Assert one pure projection behavior.
 *
 * @param bool   $condition Observed result.
 * @param string $message Failure label.
 * @return void
 * @throws RuntimeException When the projection contract fails.
 */
function mcp_projection_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This exception is a local CLI test assertion, not user-facing output.
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/mcp/class-free-library-mcp-oauth-projection.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-delegated-upload-service.php';

$native    = array(
	'id'                    => 9,
	'sharing_token'         => 'entity-credential',
	'profile_sharing_token' => 'profile-credential',
	'items'                 => array(
		(object) array(
			'share_url'     => 'https://library.example.test/item?share_token=entity-credential',
			'share_token'   => 'nested-credential',
			'access_token'  => 'provider-credential',
			'refresh_token' => 'provider-refresh',
			'description'   => 'https://www.googleapis.com/upload/drive/v3/files?upload_id=provider-session',
			'permalink'     => 'https://library.example.test/item?sharing_token=url-credential',
			'profile_url'   => 'https://library.example.test/person?profile_sharing_token=profile-url-credential',
		),
	),
);
$projected = Free_Library_MCP_OAuth_Projection::project( $native );
$encoded   = wp_json_encode( $projected );
mcp_projection_check( 9 === $projected['id'] && is_object( $projected['items'][0] ), 'Ordinary data and object envelopes survive.' );
foreach ( array( 'entity-credential', 'profile-credential', 'nested-credential', 'provider-credential', 'provider-refresh', 'provider-session', 'url-credential', 'profile-url-credential' ) as $secret ) {
	mcp_projection_check( false === strpos( $encoded, $secret ), 'Incidental reusable credential escaped projection.' );
}
mcp_projection_check( 'entity-credential' === $native['sharing_token'] && 'provider-session' === substr( $native['items'][0]->description, -16 ), 'Projection must not mutate native stored or returned data.' );
$explicit = Free_Library_MCP_OAuth_Projection::project( $native, true );
mcp_projection_check( 'entity-credential' === $explicit['sharing_token'] && 'nested-credential' === $explicit['items'][0]->share_token, 'Explicit admitted entity sharing may return its credential.' );
mcp_projection_check( ! isset( $explicit['profile_sharing_token'] ) && ! isset( $explicit['items'][0]->access_token ) && ! isset( $explicit['items'][0]->refresh_token ) && false === strpos( wp_json_encode( $explicit ), 'profile-url-credential' ), 'Profile and provider credentials remain excluded from explicit entity sharing.' );

$local_url = rest_url( 'free-library/v1/uploads/delegated/' . str_repeat( 'a', 64 ) ) . '?upload_cap=' . str_repeat( 'b', 60 ) . '.' . str_repeat( 'c', 43 );
mcp_projection_check( array( 'upload_url' => $local_url ) === Free_Library_MCP_OAuth_Projection::project( array( 'upload_url' => $local_url ) ), 'Only canonical local upload capability URLs pass final projection.' );
foreach ( array( 'https://www.googleapis.com/upload/drive/v3/files?upload_id=secret', 'https://elsewhere.example.test/upload', str_replace( '/cms/', '/other/', $local_url ) ) as $unsafe_url ) {
	$refused = false;
	try {
		Free_Library_MCP_OAuth_Projection::project( array( 'upload_url' => $unsafe_url ) );
	} catch ( RuntimeException $error ) {
		$refused = true;
	}
	mcp_projection_check( $refused, 'An unmediated upload result must fail closed.' );
}

$deep = array();
for ( $depth = 0; $depth < 34; ++$depth ) {
	$deep = array( 'nested' => $deep );
}
foreach ( array( $deep, array_fill( 0, 20001, 'bounded' ) ) as $oversized ) {
	$refused = false;
	try {
		Free_Library_MCP_OAuth_Projection::project( $oversized );
	} catch ( RuntimeException $error ) {
		$refused = true;
	}
	mcp_projection_check( $refused, 'Projection traversal must remain bounded.' );
}

echo "MCP OAuth projection tests passed.\n";

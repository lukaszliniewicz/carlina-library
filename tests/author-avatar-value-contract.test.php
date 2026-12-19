<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Contract fixture naming convention.
/**
 * Pure avatar returned-cell admission and existing key projection contract.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Unit-only parser shim; native acceptance may preload the WordPress parser.
	 *
	 * @param string $url URL to parse.
	 * @return array|false Parsed components or parser failure.
	 */
	function wp_parse_url( $url ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Unit shim; native acceptance preloads the actual WordPress parser.
		return parse_url( $url );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-author-response-projection.php';

/**
 * Fail with the finite case label, without printing the supplied value.
 *
 * @param bool   $condition Assertion result.
 * @param string $label Case label.
 */
function avatar_value_assert( bool $condition, string $label ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture failure output.
		fwrite( STDERR, "FAIL: {$label}\n" );
		exit( 1 );
	}
}

$throwing_stringable = new class() {
	/**
	 * Prove object conversion is never attempted.
	 *
	 * @return never
	 * @throws RuntimeException If admission attempts object conversion.
	 */
	public function __toString(): string {
		throw new RuntimeException( 'Avatar objects must not be cast.' );
	}
};
$preserved           = array(
	false,
	null,
	'',
	'https://example.test/avatar.jpg',
	'HTTP://EXAMPLE.test:8080/A%2fb?Signature=A%2Bb%3D&x=1&x=2#Photo',
	'https://example.test:8443/zażółć/画像.jpg?q=%E2%9C%93&token=a+b%2Fc#fragment',
);
foreach ( $preserved as $index => $value ) {
	avatar_value_assert( Free_Library_Author_Response_Projection::avatar_value( $value ) === $value, 'preserved cell ' . $index );
}

$rejected = array(
	true,
	0,
	42,
	1.5,
	array(),
	array( 'url' => 'https://example.test/avatar.jpg' ),
	new stdClass(),
	$throwing_stringable,
	STDIN,
	'0',
	'/avatar.jpg',
	'//example.test/avatar.jpg',
	'data:image/png;base64,a',
	'javascript:alert(1)',
	'ftp://example.test/avatar.jpg',
	'https:example.test/avatar.jpg',
	'https:///avatar.jpg',
	'https://',
	'https://user@example.test/avatar.jpg',
	'https://@example.test/avatar.jpg',
	'https://0@example.test/avatar.jpg',
	'https://:pass@example.test/avatar.jpg',
	'https://user:@example.test/avatar.jpg',
	'https://:0@example.test/avatar.jpg',
	'https://example.test\\@other.test/avatar.jpg',
	"https://example.test/\xc3\x28.jpg",
	'https://example.test:99999/avatar.jpg',
);
foreach ( array_merge( range( 0, 32 ), array( 127 ) ) as $byte ) {
	$rejected[] = 'https://example.test/avatar' . chr( $byte ) . '.jpg';
}
foreach ( $rejected as $index => $value ) {
	avatar_value_assert( '' === Free_Library_Author_Response_Projection::avatar_value( $value ), 'rejected cell ' . $index );
}

// Existing key projections retain present values and input order, without admission.
$input    = array(
	'photo_url'           => $throwing_stringable,
	'name'                => null,
	'private_note'        => 'excluded',
	'id'                  => '7',
	'network_user_avatar' => array( 'unchanged' ),
	'role'                => false,
);
$preimage = $input;
avatar_value_assert(
	array(
		'name' => null,
		'id'   => '7',
	) === Free_Library_Author_Response_Projection::record( $input ),
	'record keys, types and order'
);
avatar_value_assert(
	array(
		'photo_url' => $throwing_stringable,
		'name'      => null,
		'id'        => '7',
		'role'      => false,
	) === Free_Library_Author_Response_Projection::item_contributor( $input ),
	'contributor keys, types and order'
);
avatar_value_assert(
	array(
		'photo_url'           => $throwing_stringable,
		'name'                => null,
		'id'                  => '7',
		'network_user_avatar' => array( 'unchanged' ),
	) === Free_Library_Author_Response_Projection::profile( $input ),
	'profile keys, types and order'
);
avatar_value_assert( $preimage === $input, 'projection input remains unchanged' );

echo 'Avatar value contract passed (' . ( count( $preserved ) + count( $rejected ) ) . " cells and existing projections).\n";

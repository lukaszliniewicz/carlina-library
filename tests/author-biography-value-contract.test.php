<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Contract fixture naming convention.
/**
 * Pure biography formatting-cell predicate contract.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-author-response-projection.php';

/**
 * Stop at a finite case label without printing the supplied value.
 *
 * @param bool   $condition Assertion outcome.
 * @param string $label Case label.
 */
function biography_value_assert( bool $condition, string $label ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture failure output.
		fwrite( STDERR, "FAIL: {$label}\n" );
		exit( 1 );
	}
}

$throwing_stringable = new class() {
	/**
	 * Prove no object conversion occurs.
	 *
	 * @return never
	 * @throws RuntimeException If the predicate casts an object.
	 */
	public function __toString(): string {
		throw new RuntimeException( 'Biography objects must not be cast.' );
	}
};
$error_equivalent    = (object) array(
	'errors'     => array( 'private_code' => array( 'Private provider message.' ) ),
	'error_data' => array( 'private_code' => array( 'status' => 418 ) ),
);
$supported           = array( null, false, true, 0, 7, -1, 1.5, '', '0', 'Biography', 'zażółć 画像' );
$unsupported         = array( array(), array( 'private' => true ), new stdClass(), $error_equivalent, $throwing_stringable, STDIN );
foreach ( $supported as $index => $value ) {
	biography_value_assert( Free_Library_Author_Response_Projection::biography_value_is_supported( $value ), 'supported cell ' . $index );
}
foreach ( $unsupported as $index => $value ) {
	biography_value_assert( ! Free_Library_Author_Response_Projection::biography_value_is_supported( $value ), 'unsupported cell ' . $index );
}
echo 'Biography value contract passed (' . ( count( $supported ) + count( $unsupported ) ) . " cells).\n";

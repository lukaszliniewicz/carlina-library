<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- A double for tests.
/**
 * The three rights functions that taking in and publishing editions call, as
 * small as the tests need them. Left out when the real class is loaded.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

if ( ! class_exists( 'Free_Library_Bibliography_Service', false ) ) {
	final class Free_Library_Bibliography_Service {
		public static function normalize_rights( mixed $rights ): array|WP_Error {
			if ( ! is_array( $rights ) || ! in_array( $rights['basis'] ?? null, array( '', 'public_domain', 'own', 'permission' ), true )
				|| array_diff( array_keys( $rights ), array( 'basis', 'from', 'date', 'note' ) ) ) {
				return new WP_Error( 'bibliography_rights_invalid', 'x', array( 'status' => 400 ) );
			}
			return array_merge( array( 'basis' => '', 'from' => '', 'date' => '', 'note' => '' ), $rights );
		}
		public static function rights_from_extra( mixed $raw ): ?array {
			return json_decode( (string) $raw, true )['rights'] ?? null;
		}
		public static function extra_with_rights( ?string $raw, array $rights, int $user_id ): string|WP_Error {
			$extra           = (array) json_decode( (string) $raw, true );
			$extra['rights'] = $rights + array( 'recorded' => array( 'by' => $user_id ) );
			return (string) json_encode( $extra );
		}
	}
}

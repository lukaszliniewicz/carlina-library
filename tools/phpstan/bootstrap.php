<?php
/**
 * Minimal analysis-only symbols for the bounded PHPStan lane.
 *
 * Do not load the full runtime helper surface here. Passive LMS declarations
 * supply their actual principal and decision types without invoking providers.
 */

if ( ! defined( 'FREE_LIBRARY_PREFIX' ) ) {
	define( 'FREE_LIBRARY_PREFIX', 'free_library' );
}
if ( ! defined( 'FREE_LIBRARY_PLUGIN_DIR' ) ) {
	define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__, 2 ) . '/free-library/' );
}
if ( ! defined( 'FREE_LIBRARY_PLUGIN_URL' ) ) {
	define( 'FREE_LIBRARY_PLUGIN_URL', 'https://library.invalid/free-library/' );
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'WPINC' ) ) {
	define( 'WPINC', 'wp-includes' );
}
if ( ! defined( 'COOKIEHASH' ) ) {
	define( 'COOKIEHASH', md5( 'https://library.invalid' ) );
}

if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
	require_once __DIR__ . '/../../free-library/includes/core/class-free-library-lms-projection-classifier.php';
}

if ( ! class_exists( 'Free_Library_LMS_Adapter' ) ) {
	require_once __DIR__ . '/../../free-library/includes/core/class-free-library-lms-adapter.php';
}

if ( ! class_exists( 'Free_Library_Membership_Adapter' ) ) {
	final class Free_Library_Membership_Adapter {
		public static function is_approved_principal( $user_id ): bool {
			unset( $user_id );
			return false;
		}

		public static function current_user_has_member_access(): bool {
			return false;
		}
	}
}

if ( ! function_exists( 'free_library_localization_migration_ready' ) ) {
	function free_library_localization_migration_ready(): bool {
		return true;
	}
}

if ( ! function_exists( 'free_library_parse_date_for_sql' ) ) {
	/**
	 * @param mixed $value Date-like input accepted by the runtime helper.
	 * @return mixed
	 */
	function free_library_parse_date_for_sql( $value ) {
		return $value;
	}
}

if ( ! function_exists( 'free_library_decode_input' ) ) {
	/**
	 * @param mixed $data
	 * @return ($data is string ? string : mixed)
	 */
	function free_library_decode_input( $data ) { return $data; }
}

if ( ! function_exists( 'free_library_assert_item_library_writable' ) ) {
	/**
	 * @param mixed $item
	 * @return true|WP_Error
	 */
	function free_library_assert_item_library_writable( $item ) { unset( $item ); return true; }
}

if ( ! function_exists( 'free_library_user_can_edit_item' ) ) {
	/**
	 * @param mixed $item
	 * @param array<string,mixed> $params
	 */
	function free_library_user_can_edit_item( $item, array $params = array(), int $user_id = 0 ): bool { unset( $item, $params, $user_id ); return false; }
}

if ( ! function_exists( 'free_library_get_item_permalink' ) ) {
	/** @param int|string $item_id_or_slug */
	function free_library_get_item_permalink( $item_id_or_slug ): string { unset( $item_id_or_slug ); return ''; }
}

if ( ! function_exists( 'free_library_current_user_has_member_access' ) ) {
	function free_library_current_user_has_member_access(): bool {
		return false;
	}
}

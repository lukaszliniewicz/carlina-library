<?php
/** Synthetic LMS authority for isolated reader tests, never a runtime plugin. */
if ( ! defined( 'ABSPATH' ) ) exit;
if ( class_exists( 'IARF_LMS_Library_Gateway', false ) ) {
    throw new RuntimeException( 'Refusing to replace an existing LMS gateway.' );
} else {
final class IARF_LMS_Library_Gateway {
    const CONTRACT_VERSION = 1;
    public static $allowed_user_id = 0;

		/**
		 * Exact synthetic published membership used by reader delivery fixtures.
		 *
		 * @var array<int>
		 */
		public static $published_version_ids = array( 111 );
    public static function contract_version() { return 1; }
    public static function readiness() {
        return array( 'contract_version' => 1, 'ready' => true, 'status' => 'ready', 'reason' => 'fixture_ready', 'installed_db_version' => '1.0.0', 'required_db_version' => '1.0.0' );
    }
    public static function authorize_projection( $course_id, $action, $user_id = null ) {
        $allowed_user = self::$allowed_user_id ?: (int) get_option( 'reader_fixture_allowed_user', 0 );
        $allowed = $allowed_user > 0 && $allowed_user === (int) $user_id;
        return array( 'contract_version' => 1, 'decision' => $allowed ? 'allow' : 'deny', 'reason' => $allowed ? 'fixture_member' : 'fixture_denied', 'course_id' => (int) $course_id, 'published_revision_id' => 1 );
    }
		/**
		 * Prove exact synthetic published membership for the current principal.
		 *
		 * @param mixed $course_id Synthetic owning course.
		 * @param mixed $version_id Synthetic canonical version.
		 * @param mixed $user_id Explicit synthetic principal.
		 * @return array<string,mixed>
		 */
		public static function authorize_published_media_read( $course_id, $version_id, $user_id = null ) {
			$projection = self::authorize_projection( $course_id, 'content', $user_id );
			$allowed    = 'allow' === $projection['decision'] && in_array( (int) $version_id, self::$published_version_ids, true );
			return array(
				'decision'           => $allowed ? 'allow' : 'deny',
				'reason'             => $allowed ? 'published_content_allowed' : 'published_source_not_found',
				'course_id'          => (int) $course_id,
				'library_version_id' => (int) $version_id,
				'contract_version'   => 1,
			);
		}
    public static function canonical_url( $course_id, $user_id = 0 ) {
        return array_merge( self::authorize_projection( $course_id, 'overview', $user_id ), array( 'url' => 'http://127.0.0.1/fixture-course/' ) );
    }
}
}

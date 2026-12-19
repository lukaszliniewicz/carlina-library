<?php
/**
 * Disposable compatibility fixture used only by the packaged-installation
 * matrix. The runner appends the two exact committed gateway sources after
 * generating a provenance manifest and checksum record.
 *
 * Plugin Name: Free Library matrix IARF LMS gateway fixture
 * Description: Minimal local-only dependency surface for gateway contract tests.
 * Version: 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class IARF_LMS_DB_Installer {
	public static function db_version() {
		return '1.0.0';
	}
}

final class IARF_LMS_Access_Policy {
	public static function course( $course_id ) {
		$course_id = (int) $course_id;
		if ( 73 !== $course_id ) {
			return null;
		}
		return (object) array(
			'id'                    => 73,
			'status'                => 'published',
			'published_revision_id' => 91,
			'access_mode'           => 'public',
		);
	}

	public static function can_view_overview( $course, $user_id ) {
		return is_object( $course ) && 73 === (int) ( $course->id ?? 0 ) && (int) $user_id > 0;
	}

	public static function can_view_content( $course, $user_id ) {
		return self::can_view_overview( $course, $user_id );
	}

	public static function can_manage( $course, $user_id ) {
		return self::can_view_overview( $course, $user_id );
	}
}

final class IARF_LMS_Permalink_Service {
	public static function course_url( $course ) {
		return is_object( $course ) && 73 === (int) ( $course->id ?? 0 ) ? home_url( '/matrix-lms/course-73/' ) : '';
	}
}

final class IARF_LMS_Publication_Service {
	public function get_published_snapshot( $course_id ) {
		return 73 === (int) $course_id ? array(
			'course'                => array( 'id' => 73, 'access_mode' => 'public' ),
			'published_revision_id' => 91,
		) : array();
	}

	public function get_last_published_snapshot( $course_id ) {
		return $this->get_published_snapshot( $course_id );
	}
}

final class IARF_LMS_Localization_Service {
	public function assert_media_upload_context( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision ) {
		return array(
			'course_id'         => (int) $course_id,
			'entity_type'       => (string) $entity_type,
			'entity_id'         => (int) $entity_id,
			'role'              => (string) $role,
			'language_code'     => (string) $language_code,
			'timeline_group'    => (string) $timeline_group,
			'expected_revision' => (int) $expected_revision,
		);
	}
}

function iarf_user_can_manage_lms_courses( $user_id ) {
	return (int) $user_id > 0;
}

function free_library_matrix_install_lms_tables() {
	global $wpdb;
	foreach ( array(
		'iarf_lms_courses'          => 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY',
		'iarf_lms_syllabus'         => 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL',
		'iarf_lms_attachments'      => 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, file_version_id BIGINT UNSIGNED NOT NULL DEFAULT 0',
		'iarf_lms_enrollment'       => 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL',
		'iarf_lms_course_languages' => 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, translator_user_id BIGINT UNSIGNED NOT NULL',
		'iarf_lms_course_staff'     => 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL',
		'iarf_lms_media_tracks'     => 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, readiness_status VARCHAR(32) NOT NULL DEFAULT \'ready\'',
		'iarf_lms_media_sources'    => 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY, track_id BIGINT UNSIGNED NOT NULL, library_version_id BIGINT UNSIGNED NOT NULL, readiness_status VARCHAR(32) NOT NULL DEFAULT \'ready\'',
		'iarf_lms_course_revisions' => 'id BIGINT UNSIGNED NOT NULL PRIMARY KEY, course_id BIGINT UNSIGNED NOT NULL, revision_state VARCHAR(32) NOT NULL DEFAULT \'published\', published_at DATETIME NULL, payload LONGTEXT NULL',
	) as $suffix => $columns ) {
		$table = $wpdb->prefix . $suffix;
		$wpdb->query( "CREATE TABLE {$table} ({$columns}) ENGINE=InnoDB" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed fixture-owned table names and columns.
	}
	$wpdb->replace( $wpdb->prefix . 'iarf_lms_courses', array( 'id' => 73 ), array( '%d' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Retain a nonempty historical pin to prove it cannot authorize a retired translated-document upload.
	$attachment_inserted = $wpdb->insert(
		$wpdb->prefix . 'iarf_lms_attachments',
		array(
			'id'              => 7,
			'course_id'       => 73,
			'file_version_id' => 77,
		),
		array( '%d', '%d', '%d' )
	);
	if ( 1 !== $attachment_inserted ) {
		throw new RuntimeException( 'Could not seed the synthetic translated-document source attachment.' );
	}
	update_option( 'iarf_lms_db_version', IARF_LMS_DB_Installer::db_version() );
	update_option( 'iarf_lms_localization_migration_pending', 0 );
	update_option( 'iarf_lms_state_migration_pending', 0 );
	update_option( 'iarf_lms_learning_migration_pending', 0 );
}

register_activation_hook( __FILE__, 'free_library_matrix_install_lms_tables' );

require_once __DIR__ . '/inc/lms/services/class-library-gateway.php';
require_once __DIR__ . '/inc/lms/services/class-library-authoring-gateway.php';

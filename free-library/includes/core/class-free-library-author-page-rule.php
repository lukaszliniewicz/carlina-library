<?php
/**
 * Whether a person has a page, and whether search engines are told of it.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once __DIR__ . '/class-free-library-policy-service.php';
}
if ( ! class_exists( 'Free_Library_Creator_Presentation_Adapter' ) ) {
	require_once __DIR__ . '/class-free-library-creator-presentation-adapter.php';
}

/** The parts of the author page rule which SQL cannot answer alone. */
final class Free_Library_Author_Page_Rule {

	/**
	 * Whether a published contents entry which this reader finds names the person.
	 *
	 * @param int $author_id Author ID.
	 * @return bool|WP_Error WP_Error when the read failed, which is not an answer of no.
	 */
	public static function has_contents_entries( $author_id ) {
		if ( ! class_exists( 'Free_Library_Contents_Search' ) ) {
			$file = dirname( __DIR__ ) . '/services/class-free-library-contents-search.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
		if ( ! class_exists( 'Free_Library_Contents_Search' ) ) {
			return false;
		}
		return ( new Free_Library_Contents_Search() )->has_entries_by( (int) $author_id );
	}

	/**
	 * Whether the Library has enough to say about a person for their page to be
	 * indexed. The sitemap applies the same rule to everybody at once.
	 *
	 * @param int $author_id Author ID.
	 * @return bool False also when a read fails: an unknown page is not offered for indexing.
	 */
	public static function is_indexable( $author_id ) {
		global $wpdb;
		$spec = Free_Library_Policy_Service::begin_anonymous_index_query( array( 'top_level' => false ) );
		if ( ! $spec->is_valid() ) {
			return false;
		}
		$with_biography = self::visible_profile_biographies( $spec, (int) $author_id );
		if ( null === $with_biography ) {
			return false;
		}
		$query = $spec->author_indexable_query( (int) $author_id, $with_biography );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The policy-owned query contains only fixed SQL fragments and typed values.
		$found = $wpdb->get_var( $wpdb->prepare( $query['sql'], $query['params'] ) );
		return ! empty( $found ) && empty( $wpdb->last_error );
	}

	/**
	 * Find which of the otherwise thin authors have a profile biography that the
	 * current reader may see.
	 *
	 * @param Free_Library_Anonymous_Index_Query_Spec $spec      Current anonymous specification.
	 * @param int                                     $author_id One author, or 0 for all.
	 * @return array<int,int>|null Author IDs, or null when they could not all be read.
	 */
	public static function visible_profile_biographies( $spec, $author_id = 0 ) {
		global $wpdb;
		$query = $spec->author_profile_biography_query( $author_id );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The policy-owned query contains only fixed SQL fragments and typed values.
		$rows = $wpdb->get_results( $wpdb->prepare( $query['sql'], $query['params'] ) );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || count( $rows ) > Free_Library_Anonymous_Index_Query_Spec::MAX_MARKER_ROWS ) {
			return null;
		}
		$visible = array();
		foreach ( $rows as $row ) {
			if ( self::profile_biography_is_visible( (int) ( $row->network_user_id ?? 0 ) ) ) {
				$visible[] = (int) $row->id;
			}
		}
		return $visible;
	}

	/**
	 * Follow the author page: the configured profile field first, then the
	 * WordPress biography, and nothing where the member hid it.
	 *
	 * @param int $user_id Host user ID.
	 * @return bool
	 */
	private static function profile_biography_is_visible( $user_id ) {
		if ( $user_id < 1 ) {
			return false;
		}
		$biography = '';
		if ( Free_Library_Creator_Presentation_Adapter::profile_field_provider_available() ) {
			$field = get_option( 'free_library_bp_bio_field_name', 'Bio' );
			if ( ! empty( $field ) ) {
				if ( ! Free_Library_Creator_Presentation_Adapter::profile_field_is_visible( $user_id, $field ) ) {
					return false;
				}
				$biography = Free_Library_Creator_Presentation_Adapter::profile_field_value( $user_id, $field );
			}
		}
		if ( empty( $biography ) && Free_Library_Creator_Presentation_Adapter::wordpress_biography_is_visible( $user_id ) ) {
			$biography = get_the_author_meta( 'description', $user_id );
		}
		return is_string( $biography ) && '' !== trim( wp_strip_all_tags( $biography ) );
	}
}

<?php
/**
 * Stand-in for the contents search, answering what a test asks of it.
 *
 * Set $GLOBALS['contents_search_answer'] to true, false or a WP_Error.
 *
 * @package FreeLibrary\Tests
 */

if ( ! class_exists( 'Free_Library_Contents_Search', false ) ) {
	final class Free_Library_Contents_Search {
		public function has_entries_by( $author_id ) {
			$GLOBALS['contents_search_asked'][] = $author_id;
			return $GLOBALS['contents_search_answer'] ?? false;
		}
	}
}

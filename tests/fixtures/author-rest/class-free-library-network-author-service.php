<?php
/**
 * Controlled host author resolver for the REST boundary fixture.
 *
 * @package FreeLibraryTests
 */

/**
 * Keep author-resolution boundary tests independent of the host service.
 */
final class Free_Library_Network_Author_Service {

	/**
	 * Record one completed resolver call and return its selected result.
	 *
	 * @param int $user_id Canonical WordPress user ID.
	 * @return mixed Selected resolver result.
	 */
	public function ensure( $user_id ) {
		$GLOBALS['author_resolver_calls'][] = $user_id;
		return $GLOBALS['author_resolver_result'];
	}
}

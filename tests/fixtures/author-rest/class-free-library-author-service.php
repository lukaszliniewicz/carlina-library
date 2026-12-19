<?php
/**
 * Controlled author-save result for the REST boundary fixture.
 *
 * @package FreeLibraryTests
 */

/**
 * Keep controller response tests independent of service persistence tests.
 */
final class Free_Library_Author_Service {

	/**
	 * Record one finite alias append and return its selected completion result.
	 *
	 * @param mixed $id Exact expected author identity.
	 * @param mixed $slug Exact profile slug.
	 * @param mixed $alias Single alias input.
	 * @return mixed Selected result or the successful append contract.
	 */
	public function append_author_alias( $id, $slug, $alias ) {
		$GLOBALS['author_append_calls'][] = array( $id, $slug, $alias );
		if ( ! empty( $GLOBALS['author_append_replace_driver'] ) ) {
			Author_Boundary_WPDB::bind_global_database( new Author_Boundary_WPDB() );
		}
		if ( array_key_exists( 'author_append_result', $GLOBALS ) ) {
			return $GLOBALS['author_append_result'];
		}
		return array(
			'id'      => $id,
			'slug'    => $slug,
			'alias'   => array(
				'name' => $alias['name'],
				'type' => $alias['type'] ?? 'pseudonym',
			),
			'created' => true,
		);
	}

	/**
	 * Record one canonical save invocation and return its selected result.
	 *
	 * @param array $params Author request fields.
	 * @return mixed Selected result or the actual successful service identity contract.
	 */
	public function save_author_details( $params ) {
		$GLOBALS['author_save_calls'][] = $params;
		if ( ! empty( $GLOBALS['author_save_replace_driver'] ) ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Model a service that completed after the captured driver was replaced.
			$GLOBALS['wpdb'] = new Author_Boundary_WPDB();
		}
		if ( array_key_exists( 'author_save_result', $GLOBALS ) ) {
			return $GLOBALS['author_save_result'];
		}
		return array(
			'id'   => $params['author_id'] ?? 10,
			'slug' => $params['slug'] ?? 'created-author',
		);
	}
}

<?php
/**
 * Explicit local-storage stand-in for the taxonomy preflight fixture.
 *
 * @package FreeLibraryTests
 */

/** Keep storage effects observable without initializing WordPress storage. */
final class Free_Library_Local_Storage {

	/**
	 * Observe folder access after taxonomy admission.
	 *
	 * @return string Synthetic item folder.
	 */
	public function get_item_folder_path() {
		$GLOBALS['taxonomy_service_local_calls'][] = 'folder';
		return 'items/item_501/';
	}

	/**
	 * Preserve the fixture's inert move result.
	 *
	 * @return bool Always successful.
	 */
	public function move_file() {
		return true;
	}

	/**
	 * Preserve the fixture's inert upload result.
	 *
	 * @return bool Always successful.
	 */
	public function upload_file() {
		return true;
	}

	/**
	 * Keep filesystem reads outside this SQL preflight fixture.
	 *
	 * @return bool No physical path.
	 */
	public function get_path() {
		return false;
	}

	/**
	 * Preserve the fixture's ordinary reference classification.
	 *
	 * @return bool No protected reference.
	 */
	public static function is_protected_reference() {
		return false;
	}
}

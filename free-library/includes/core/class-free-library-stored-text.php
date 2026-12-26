<?php
/**
 * Text as it was written.
 *
 * Titles, names and descriptions are stored with the slashes WordPress adds to
 * form input. This is for reading them back from the database, and never for
 * what a request brings: REST, MCP and WP-CLI input has no such slashes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read stored text. */
final class Free_Library_Stored_Text {
	/**
	 * The text of one column.
	 *
	 * @param mixed $stored Value read from the database.
	 */
	public static function read( mixed $stored ): string {
		return is_scalar( $stored ) ? stripslashes( (string) $stored ) : '';
	}
}

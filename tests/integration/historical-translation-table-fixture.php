<?php
/**
 * Explicit historical storage setup shared by disposable import rehearsals.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

/**
 * Return the fixed historical translation table for explicit import rehearsals.
 *
 * @param wpdb $connection Captured native fixture connection.
 * @return string Exact historical translation table name.
 */
function editorial_rehearsal_translation_retirement_table( wpdb $connection ): string {
	return $connection->prefix . 'free_library_item_translations';
}

/**
 * Create the one supported historical translation table in an admitted fixture.
 *
 * @param wpdb   $connection Disposable native connection.
 * @param string $table Exact historical table name.
 * @return void Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_create_table( wpdb $connection, string $table ): void {
	$sql = $connection->prepare(
		'CREATE TABLE %i (
		`id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		`item_id` BIGINT(20) UNSIGNED NOT NULL,
		`language` VARCHAR(100) NOT NULL,
		`type` VARCHAR(50) NOT NULL,
		`source_type` VARCHAR(20) DEFAULT NULL,
		`source_value` TEXT,
		`notes` TEXT,
		`is_encrypted` TINYINT(1) NOT NULL DEFAULT 0,
		`original_filename` TEXT,
		PRIMARY KEY (`id`),
		KEY `item_id` (`item_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
		$table
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Disposable historical setup uses the fixed CREATE template with a prepared table identifier.
	$result = $connection->query( $sql );
	editorial_rehearsal_assert( true === $result && '' === $connection->last_error, 'Translation retirement fixture table creation failed.' );
}

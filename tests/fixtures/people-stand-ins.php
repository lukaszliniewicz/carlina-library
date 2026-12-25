<?php
/**
 * Stand-ins for the identifiers and former addresses of people, doing over the
 * test's tables what their classes promise. Declared before the merge, which
 * then does not load the real ones.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/** Identifiers, one of each scheme for each person. */
final class Free_Library_Author_Identifiers {
	/** Whether the next write fails. */
	public static bool $fails = false;

	public static function of( array $author_ids ): array|WP_Error {
		global $wpdb;
		$found = array();
		foreach ( $wpdb->get_results( 'SELECT * FROM wp_free_library_author_identifiers WHERE author_id IN (' . implode( ',', array_map( 'intval', $author_ids ) ) . ') ORDER BY author_id, scheme' ) as $row ) {
			$found[ (int) $row->author_id ][ $row->scheme ] = $row->value;
		}
		return $found;
	}

	public static function take_over( int $to, array $from ): array|WP_Error {
		global $wpdb;
		$lost = array();
		foreach ( $from as $source ) {
			$held = self::of( array( $to ) )[ $to ] ?? array();
			foreach ( self::of( array( $source ) )[ $source ] ?? array() as $scheme => $value ) {
				if ( ! isset( $held[ $scheme ] ) ) {
					$wpdb->update(
						'wp_free_library_author_identifiers',
						array( 'author_id' => $to ),
						array(
							'author_id' => $source,
							'scheme'    => $scheme,
						)
					);
				} elseif ( $held[ $scheme ] !== $value ) {
					$lost[] = array(
						'author_id' => $source,
						'scheme'    => $scheme,
						'value'     => $value,
					);
				}
			}
			$wpdb->delete( 'wp_free_library_author_identifiers', array( 'author_id' => $source ) );
		}
		if ( self::$fails ) {
			self::$fails = false;
			return new WP_Error( 'author_identifier_write_failed' );
		}
		return $lost;
	}
}

/** Former addresses of people. */
final class Free_Library_Author_Addresses {
	public static bool $fails = false;

	public static function take_over( int $to, array $from ): true|WP_Error {
		global $wpdb;
		foreach ( $from as $source ) {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO wp_free_library_author_addresses (slug, author_id) SELECT slug, %d FROM wp_free_library_authors WHERE id = %d', $to, $source ) );
			$wpdb->update( 'wp_free_library_author_addresses', array( 'author_id' => $to ), array( 'author_id' => $source ) );
		}
		if ( self::$fails ) {
			self::$fails = false;
			return new WP_Error( 'author_address_write_failed' );
		}
		return true;
	}
}

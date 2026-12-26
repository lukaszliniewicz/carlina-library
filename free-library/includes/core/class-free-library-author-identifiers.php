<?php
/**
 * A person's identifiers elsewhere, and how sure we are who the person is (ADR-0207).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

/**
 * One identifier of each scheme for a person. They are checked for their form
 * and check digit, never looked up. Readers get them only once the person is
 * confirmed.
 */
final class Free_Library_Author_Identifiers {
	const SCHEMES     = array( 'viaf', 'wikidata', 'isni', 'orcid' );
	const CERTAINTIES = array( 'printed', 'probable', 'confirmed' );
	// Longest note on why we are sure, in characters.
	const NOTE_LENGTH = 2000;

	// Where a person's record stands at each scheme's own service.
	private const ADDRESSES = array(
		'viaf'     => 'https://viaf.org/viaf/',
		'wikidata' => 'https://www.wikidata.org/wiki/',
		'isni'     => 'https://isni.org/isni/',
		'orcid'    => 'https://orcid.org/',
	);

	// The addresses people copy, which hold the identifier.
	private const PREFIXES = array(
		'viaf'     => 'viaf\.org/viaf/',
		'wikidata' => 'wikidata\.org/(?:entity|wiki)/',
		'isni'     => 'isni\.org/isni/',
		'orcid'    => 'orcid\.org/',
	);

	/**
	 * The stored form of an identifier.
	 *
	 * @param string $scheme One of SCHEMES.
	 * @param string $value  A bare value or an address.
	 * @return string Empty when it is not one.
	 */
	public static function normalise( string $scheme, string $value ): string {
		if ( ! isset( self::PREFIXES[ $scheme ] ) ) {
			return '';
		}
		$value = trim( $value );
		if ( 1 === preg_match( '#^(?:https?://)?(?:www\.)?' . self::PREFIXES[ $scheme ] . '([^/?\#]+)/?$#i', $value, $found ) ) {
			$value = $found[1];
		}
		if ( 'viaf' === $scheme ) {
			return 1 === preg_match( '/^[0-9]{1,22}$/D', $value ) && '' !== trim( $value, '0' ) ? $value : '';
		}
		if ( 'wikidata' === $scheme ) {
			return 1 === preg_match( '/^[Qq][1-9][0-9]{0,62}$/D', $value ) ? strtoupper( $value ) : '';
		}
		$digits = strtoupper( str_replace( array( ' ', '-' ), '', $value ) );
		if ( 1 !== preg_match( '/^[0-9]{15}[0-9X]$/D', $digits ) || self::check_digit( substr( $digits, 0, 15 ) ) !== $digits[15] ) {
			return '';
		}
		return 'orcid' === $scheme ? implode( '-', str_split( $digits, 4 ) ) : $digits;
	}

	/**
	 * The address of a stored identifier.
	 *
	 * @param string $scheme One of SCHEMES.
	 * @param string $value  Stored value.
	 * @return string Empty for an unknown scheme.
	 */
	public static function url( string $scheme, string $value ): string {
		return isset( self::ADDRESSES[ $scheme ] ) ? self::ADDRESSES[ $scheme ] . rawurlencode( $value ) : '';
	}

	/**
	 * What readers and search engines may be told: nothing until the person is
	 * confirmed.
	 *
	 * @param mixed                $certainty   Stored certainty of the person.
	 * @param array<string,string> $identifiers Stored identifiers, by scheme.
	 * @return list<array{scheme:string,value:string,url:string}>
	 */
	public static function published( mixed $certainty, array $identifiers ): array {
		$published = array();
		if ( 'confirmed' !== $certainty ) {
			return $published;
		}
		foreach ( self::SCHEMES as $scheme ) {
			if ( isset( $identifiers[ $scheme ] ) ) {
				$published[] = array(
					'scheme' => $scheme,
					'value'  => $identifiers[ $scheme ],
					'url'    => self::url( $scheme, $identifiers[ $scheme ] ),
				);
			}
		}
		return $published;
	}

	/**
	 * The identifiers of many people at once. People without any are absent.
	 *
	 * @param array<mixed> $author_ids Author IDs.
	 * @return array<int,array<string,string>>|WP_Error
	 */
	public static function of( array $author_ids ): array|WP_Error {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $author_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $ids ) {
			return array();
		}
		try {
			$rows = self::rows( $ids );
		} catch ( Throwable $error ) {
			$rows = null;
		}
		if ( null === $rows ) {
			return self::unavailable();
		}
		$found = array();
		foreach ( $rows as $row ) {
			$found[ (int) $row['author_id'] ][ (string) $row['scheme'] ] = (string) $row['value'];
		}
		return $found;
	}

	/**
	 * Store the whole set of one person; a scheme that is missing or empty is
	 * removed. Joins the caller's transaction if there is one.
	 *
	 * @param int                 $author_id Author ID.
	 * @param array<mixed>        $values    Values by scheme.
	 * @return true|WP_Error
	 */
	public static function write( int $author_id, array $values ): true|WP_Error {
		global $wpdb;
		$wanted = self::admit( $values );
		if ( is_wp_error( $wanted ) ) {
			return $wanted;
		}
		if ( $author_id <= 0 ) {
			return self::unavailable();
		}
		$owns = false;
		try {
			$active = Free_Library_Transaction_State::is_active( $wpdb );
			if ( null === $active ) {
				return self::unavailable();
			}
			if ( ! $active ) {
				if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
					return self::unavailable();
				}
				$owns = true;
			}
			$stored = self::rows( array( $author_id ) );
			$saved  = null !== $stored;
			$kept   = array();
			foreach ( $stored ?? array() as $row ) {
				$scheme = (string) $row['scheme'];
				if ( ( $wanted[ $scheme ] ?? null ) === (string) $row['value'] ) {
					$kept[ $scheme ] = true;
					continue;
				}
				$saved = $saved && false !== $wpdb->delete(
					self::table(),
					array(
						'author_id' => $author_id,
						'scheme'    => $scheme,
					)
				);
			}
			foreach ( array_diff_key( $wanted, $kept ) as $scheme => $value ) {
				$saved = $saved && false !== $wpdb->insert(
					self::table(),
					array(
						'author_id'    => $author_id,
						'scheme'       => $scheme,
						'value'        => $value,
						'date_created' => current_time( 'mysql' ),
					)
				);
			}
			if ( $owns && $saved ) {
				$saved = false !== $wpdb->query( 'COMMIT' );
				$owns  = ! $saved;
			}
			return $saved ? true : self::unavailable();
		} catch ( Throwable $error ) {
			return self::unavailable();
		} finally {
			if ( $owns ) {
				$wpdb->query( 'ROLLBACK' );
			}
		}
	}

	/**
	 * Check a submitted set and bring each value into its stored form.
	 *
	 * @param array<mixed> $values Values by scheme.
	 * @return array<string,string>|WP_Error Empty values are left out.
	 */
	public static function admit( array $values ): array|WP_Error {
		$admitted = array();
		foreach ( $values as $scheme => $value ) {
			$scheme = (string) $scheme;
			$known  = in_array( $scheme, self::SCHEMES, true );
			if ( $known && is_string( $value ) && '' === trim( $value ) ) {
				continue;
			}
			$normal = $known && is_string( $value ) ? self::normalise( $scheme, $value ) : '';
			if ( '' === $normal ) {
				return new WP_Error(
					'author_identifier_invalid',
					__( 'This is not a valid identifier. Check the value and its last character.', 'free-library' ),
					array(
						'status' => 400,
						'scheme' => $scheme,
					)
				);
			}
			$admitted[ $scheme ] = $normal;
		}
		return $admitted;
	}

	/**
	 * Give one person what others know and that person lacks, in the order
	 * given; the rest of the others' identifiers is deleted. Runs inside the
	 * caller's transaction.
	 *
	 * @param int          $to   Person who remains.
	 * @param array<mixed> $from People who are merged into them.
	 * @return list<array{author_id:int,scheme:string,value:string}>|WP_Error What could not be kept.
	 */
	public static function take_over( int $to, array $from ): array|WP_Error {
		global $wpdb;
		$from = array_values( array_diff( array_unique( array_map( 'intval', $from ) ), array( $to, 0 ) ) );
		if ( $to <= 0 || array() === $from ) {
			return array();
		}
		try {
			$held = self::of( array_merge( array( $to ), $from ) );
			if ( is_wp_error( $held ) ) {
				return $held;
			}
			$kept = $held[ $to ] ?? array();
			$lost = array();
			foreach ( $from as $author_id ) {
				foreach ( $held[ $author_id ] ?? array() as $scheme => $value ) {
					if ( ! isset( $kept[ $scheme ] ) ) {
						$moved = $wpdb->update(
							self::table(),
							array( 'author_id' => $to ),
							array(
								'author_id' => $author_id,
								'scheme'    => $scheme,
							)
						);
						if ( false === $moved ) {
							return self::unavailable();
						}
						$kept[ $scheme ] = $value;
					} elseif ( $kept[ $scheme ] !== $value ) {
						$lost[] = array(
							'author_id' => $author_id,
							'scheme'    => $scheme,
							'value'     => $value,
						);
					}
				}
				if ( false === $wpdb->delete( self::table(), array( 'author_id' => $author_id ) ) ) {
					return self::unavailable();
				}
			}
			return $lost;
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
	}

	/** Whether the table and the certainty of people are there. */
	public static function exists(): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return false;
		}
		$authors = (string) Free_Library_Database::instance()->get_table_name( 'authors' );
		foreach ( array( 'certainty', 'certainty_note' ) as $column ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
			if ( $column !== $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $authors, $wpdb->esc_like( $column ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The ISO 7064 mod 11-2 check character of fifteen digits, as ISNI and ORCID use it.
	 *
	 * @param string $digits Fifteen digits.
	 * @return string A digit or X.
	 */
	private static function check_digit( string $digits ): string {
		$total = 0;
		foreach ( str_split( $digits ) as $digit ) {
			$total = ( ( $total + (int) $digit ) * 2 ) % 11;
		}
		$check = ( 12 - $total ) % 11;
		return 10 === $check ? 'X' : (string) $check;
	}

	/**
	 * Read the stored rows of some people, in a fixed order.
	 *
	 * @param list<int> $ids Positive author IDs.
	 * @return list<array<string,mixed>>|null Null when they could not be read.
	 */
	private static function rows( array $ids ): ?array {
		global $wpdb;
		$wpdb->last_error = '';
		$placeholders     = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT author_id, scheme, value FROM %i WHERE author_id IN ({$placeholders}) ORDER BY author_id, scheme", self::table(), ...$ids ), ARRAY_A );
		return is_array( $rows ) && empty( $wpdb->last_error ) ? array_values( $rows ) : null;
	}

	/** The table's name. */
	private static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'author_identifiers' );
	}

	/** The one answer when the store cannot be read or written. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'author_identifiers_unavailable', __( 'The identifiers could not be read or saved.', 'free-library' ), array( 'status' => 500 ) );
	}
}

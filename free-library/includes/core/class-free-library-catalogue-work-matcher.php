<?php
/**
 * Books and articles the catalogue already holds.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Bibliographic_Identifiers' => __DIR__ . '/class-free-library-bibliographic-identifiers.php',
		'Free_Library_Title_Text'                => __DIR__ . '/class-free-library-title-text.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Find the catalogue items that may be the same work as one found in a folder.
 *
 * Reads only. With no owner named, items of every status, visibility and owner
 * are matched, so the results must not be shown to anyone without checking that
 * they may see each item: that is decided where a match is shown, not where it
 * is found. With an owner named, a private work of somebody else is left out.
 */
final class Free_Library_Catalogue_Work_Matcher {
	/** Most works matched in one call. */
	const MAX_WORKS = 200;
	/** Most matches given for one work. */
	const MAX_MATCHES = 5;
	/** Reasons, strongest first. */
	const REASONS = array( 'isbn', 'doi', 'title_author', 'title' );

	/**
	 * Database port.
	 *
	 * @var object
	 */
	private $wpdb;

	/**
	 * Prefix of the plugin's tables.
	 *
	 * @var string
	 */
	private $table_prefix;

	/**
	 * Configure the database port.
	 *
	 * @param object $wpdb         Object with prepare() and get_results().
	 * @param string $table_prefix Per-site WordPress prefix.
	 * @throws InvalidArgumentException When the port or prefix is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) || ! preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $table_prefix ) ) {
			throw new InvalidArgumentException( 'Invalid catalogue work matcher dependency.' );
		}
		$this->wpdb         = $wpdb;
		$this->table_prefix = $table_prefix . 'free_library_';
	}

	/**
	 * Match works with catalogue items, in at most four queries.
	 *
	 * @param list<array<string,mixed>> $works At most MAX_WORKS works, each with fields and file_title.
	 * @param int|null                  $owner Account whose private works count, 0 for none, or null for every work.
	 * @return array<int,list<array{item_id:int,reason:string}>>|null Matches by the index of each work, or null when the database fails.
	 */
	public function match( array $works, ?int $owner = null ): ?array {
		if ( count( $works ) > self::MAX_WORKS ) {
			return null;
		}
		$found = array_fill_keys( array_keys( $works ), array() );
		$isbns = array();
		$dois  = array();
		foreach ( $works as $index => $work ) {
			foreach ( $work['fields']['isbn'] ?? array() as $isbn ) {
				foreach ( self::isbn_forms( (string) $isbn ) as $form ) {
					$isbns[ $form ][ $index ] = true;
				}
			}
			$doi = strtolower( trim( (string) ( $work['fields']['doi'] ?? '' ) ) );
			if ( '' !== $doi ) {
				$dois[ $doi ][ $index ] = true;
			}
		}
		// The catalogue keeps an ISBN as it was typed, so its label may stand before the number.
		$typed = "REPLACE(REPLACE(UPPER(%s), '-', ''), ' ', '')";
		foreach ( array( 'ISBN13:', 'ISBN10:', 'ISBN:', 'ISBN' ) as $label ) {
			$typed = "REPLACE({$typed}, '{$label}', '')";
		}
		if ( ! $this->match_identifiers( 'isbn', $typed, $isbns, $found, $owner )
			|| ! $this->match_identifiers( 'doi', 'LOWER(%s)', $dois, $found, $owner )
			|| ! $this->match_titles( $works, $found, $owner ) ) {
			return null;
		}
		return array_map( array( self::class, 'strongest' ), $found );
	}

	/**
	 * The SQL condition on private works of others, and its bound value.
	 *
	 * @param int|null $owner Account, 0 for no private works, or null for all.
	 * @return array{0:string,1:list<int>}
	 */
	private static function visibility_sql( ?int $owner ): array {
		if ( null === $owner ) {
			return array( '', array() );
		}
		if ( $owner > 0 ) {
			return array( "(COALESCE(visibility, '') <> 'private' OR author_id = %d) AND ", array( $owner ) );
		}
		return array( "COALESCE(visibility, '') <> 'private' AND ", array() );
	}

	/**
	 * Match one kind of identifier against both identifier columns.
	 *
	 * @param string                            $reason isbn or doi.
	 * @param string                            $form   SQL that brings a column to the form of the values.
	 * @param array<int|string,array<int,bool>> $wanted Work indexes by identifier.
	 * @param array<int,array<int,string>>      $found  Reason by item, by work; added to.
	 * @param int|null                          $owner  Account whose private works count, 0 for none, or null for every work.
	 * @return bool False when the query fails.
	 */
	private function match_identifiers( string $reason, string $form, array $wanted, array &$found, ?int $owner = null ): bool {
		if ( ! $wanted ) {
			return true;
		}
		// An ISBN of digits only is an integer as an array key.
		$values = array_map( 'strval', array_keys( $wanted ) );
		$list   = self::placeholders( '%s', $values );
		$first  = sprintf( $form, 'identifier_1' );
		$second = sprintf( $form, 'identifier_2' );
		list( $visibility, $bound ) = self::visibility_sql( $owner );
		$rows   = $this->rows(
			"SELECT id, {$first} AS first_identifier, {$second} AS second_identifier FROM {$this->table_prefix}items WHERE {$visibility}({$first} IN ({$list}) OR {$second} IN ({$list}))",
			array_merge( $bound, $values, $values )
		);
		if ( null === $rows ) {
			return false;
		}
		foreach ( $rows as $row ) {
			foreach ( array( $row['first_identifier'], $row['second_identifier'] ) as $identifier ) {
				foreach ( array_keys( $wanted[ (string) $identifier ] ?? array() ) as $index ) {
					self::add( $found, $index, (int) $row['id'], $reason );
				}
			}
		}
		return true;
	}

	/**
	 * Match titles, minding the authors.
	 *
	 * The database finds the candidates under the column's collation, which also
	 * takes "resume" for "résumé", so each is compared again.
	 *
	 * @param list<array<string,mixed>>    $works Works.
	 * @param array<int,array<int,string>> $found Reason by item, by work; added to.
	 * @param int|null                     $owner Account whose private works count, 0 for none, or null for every work.
	 * @return bool False when a query fails.
	 */
	private function match_titles( array $works, array &$found, ?int $owner = null ): bool {
		$titles = array();
		$wanted = array();
		foreach ( $works as $index => $work ) {
			$title = (string) ( $work['fields']['title'] ?? '' );
			foreach ( array( $title, explode( ':', $title, 2 )[0], (string) ( $work['file_title'] ?? '' ) ) as $candidate ) {
				$candidate  = trim( $candidate );
				$comparable = Free_Library_Title_Text::comparable( $candidate );
				if ( '' !== $comparable ) {
					$titles[ $candidate ]            = true;
					$wanted[ $comparable ][ $index ] = true;
				}
			}
		}
		if ( ! $titles ) {
			return true;
		}
		$values = array_map( 'strval', array_keys( $titles ) );
		list( $visibility, $bound ) = self::visibility_sql( $owner );
		$rows   = $this->rows(
			"SELECT id, title FROM {$this->table_prefix}items WHERE {$visibility}title IN (" . self::placeholders( '%s', $values ) . ')',
			array_merge( $bound, $values )
		);
		if ( null === $rows ) {
			return false;
		}
		$candidates = array();
		foreach ( $rows as $row ) {
			$comparable = Free_Library_Title_Text::comparable( (string) $row['title'] );
			if ( isset( $wanted[ $comparable ] ) ) {
				$candidates[ (int) $row['id'] ] = $wanted[ $comparable ];
			}
		}
		if ( ! $candidates ) {
			return true;
		}
		$item_families = $this->item_families( array_keys( $candidates ) );
		if ( null === $item_families ) {
			return false;
		}
		foreach ( $candidates as $item_id => $indexes ) {
			foreach ( array_keys( $indexes ) as $index ) {
				$theirs = $item_families[ $item_id ] ?? array();
				// The items' names are of every role, so an edited volume is known by its editors.
				$fields = $works[ $index ]['fields'];
				$people = empty( $fields['authors'] ) ? ( $fields['contributors'] ?? array() ) : $fields['authors'];
				$ours   = self::families( array_column( $people, 'name' ) );
				if ( ! $theirs || ! $ours ) {
					self::add( $found, $index, $item_id, 'title' );
				} elseif ( array_intersect( $ours, $theirs ) ) {
					self::add( $found, $index, $item_id, 'title_author' );
				}
			}
		}
		return true;
	}

	/**
	 * Author family names of some items.
	 *
	 * @param int[] $item_ids Items.
	 * @return array<int,list<string>>|null Comparable family names by item, or null when the query fails.
	 */
	private function item_families( array $item_ids ): ?array {
		$rows = $this->rows(
			"SELECT r.item_id, COALESCE(NULLIF(r.display_name, ''), a.name) AS name FROM {$this->table_prefix}item_author_relationships r INNER JOIN {$this->table_prefix}authors a ON a.id = r.author_id WHERE r.item_id IN (" . self::placeholders( '%d', $item_ids ) . ')',
			$item_ids
		);
		if ( null === $rows ) {
			return null;
		}
		$names = array();
		foreach ( $rows as $row ) {
			$names[ (int) $row['item_id'] ][] = (string) $row['name'];
		}
		return array_map( array( self::class, 'families' ), $names );
	}

	/**
	 * The last word of each family name, which stands before a comma or at the end.
	 *
	 * One word is enough beside an equal title, and it is the same in
	 * "van der Berg, Jan" and "Jan van der Berg".
	 *
	 * @param array<int,mixed> $names Author names.
	 * @return list<string> Comparable forms.
	 */
	private static function families( array $names ): array {
		$families = array();
		foreach ( $names as $name ) {
			$words  = explode( ' ', Free_Library_Title_Text::comparable( explode( ',', (string) $name, 2 )[0] ) );
			$family = (string) end( $words );
			if ( '' !== $family ) {
				$families[] = $family;
			}
		}
		return $families;
	}

	/**
	 * The ways an ISBN may be written in the catalogue, without separators.
	 *
	 * @param string $isbn ISBN of a work.
	 * @return list<string> The 13 digits and, for the 978 range, the 10 characters.
	 */
	private static function isbn_forms( string $isbn ): array {
		$long = Free_Library_Bibliographic_Identifiers::isbn13( $isbn );
		if ( null === $long ) {
			return array();
		}
		if ( 0 !== strpos( $long, '978' ) ) {
			return array( $long );
		}
		$body = substr( $long, 3, 9 );
		$sum  = 0;
		for ( $index = 0; $index < 9; $index++ ) {
			$sum += ( 10 - $index ) * (int) $body[ $index ];
		}
		$check = ( 11 - $sum % 11 ) % 11;
		return array( $long, $body . ( 10 === $check ? 'X' : (string) $check ) );
	}

	/**
	 * Keep the strongest reason an item has for a work.
	 *
	 * @param array<int,array<int,string>> $found   Reason by item, by work.
	 * @param int                          $index   Work.
	 * @param int                          $item_id Item.
	 * @param string                       $reason  One of REASONS.
	 */
	private static function add( array &$found, int $index, int $item_id, string $reason ): void {
		$held = $found[ $index ][ $item_id ] ?? null;
		if ( null === $held || array_search( $reason, self::REASONS, true ) < array_search( $held, self::REASONS, true ) ) {
			$found[ $index ][ $item_id ] = $reason;
		}
	}

	/**
	 * Order a work's matches by strength and then by item, and keep the first few.
	 *
	 * @param array<int,string> $reasons Reason by item.
	 * @return list<array{item_id:int,reason:string}>
	 */
	private static function strongest( array $reasons ): array {
		ksort( $reasons );
		$matches = array();
		foreach ( self::REASONS as $reason ) {
			foreach ( array_keys( $reasons, $reason, true ) as $item_id ) {
				$matches[] = array(
					'item_id' => $item_id,
					'reason'  => $reason,
				);
			}
		}
		return array_slice( $matches, 0, self::MAX_MATCHES );
	}

	/**
	 * A list of placeholders for a set of values.
	 *
	 * @param string       $placeholder %s or %d.
	 * @param array<mixed> $values      Values.
	 * @return string
	 */
	private static function placeholders( string $placeholder, array $values ): string {
		return implode( ', ', array_fill( 0, count( $values ), $placeholder ) );
	}

	/**
	 * Run one read.
	 *
	 * @param string       $sql  Statement with placeholders.
	 * @param array<mixed> $args Values.
	 * @return array<int,array<string,mixed>>|null Rows, or null when the query failed.
	 */
	private function rows( string $sql, array $args ): ?array {
		try {
			// A failed read returns no rows, so only the error cell tells it from an empty one.
			if ( property_exists( $this->wpdb, 'last_error' ) ) {
				$this->wpdb->last_error = '';
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$rows = $this->wpdb->get_results( $query, 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_array( $rows ) || ( property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error ) ) {
			return null;
		}
		return $rows;
	}
}

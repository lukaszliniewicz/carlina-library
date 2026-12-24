<?php
/**
 * Look through the whole database for the names of files that are to be deleted (ADR-0199).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each text is cut into words once, and the words are looked up, so that the
 * number of files hardly matters. A name is found more often than it is used,
 * which only keeps a file. Every read fails loudly: a table that looked empty
 * because it could not be read would let its files go.
 */
final class Free_Library_Stored_File_Search {
	/** Rows read at once. */
	const CHUNK = 200;
	/** A long text is cut into words a slice at a time; a slice overlaps the next by more than a name is long. */
	const SLICE   = 262144;
	const OVERLAP = 1024;
	/** What is no part of a word. */
	const BETWEEN = '/[^\p{L}\p{M}\p{N}._\-]+/u';

	/**
	 * The tables to look through: this site's, but for those that are read
	 * under a lock just before a file goes, and those that only note files.
	 *
	 * @return list<string>
	 */
	public static function tables(): array {
		global $wpdb;
		$prefix  = (string) $wpdb->prefix;
		$skipped = array( $prefix . 'free_library_durable_jobs' );
		foreach ( array_merge( array( 'stored_files', 'stored_file_uses' ), array_keys( Free_Library_Stored_File_Uses::TABLES ) ) as $name ) {
			$skipped[] = Free_Library_Stored_Files_Table::name( $name );
		}
		$multisite = is_multisite();
		if ( $multisite ) {
			$skipped[] = (string) $wpdb->users;
			$skipped[] = (string) $wpdb->usermeta;
		}
		/**
		 * Tables that name files without using them, by their full names.
		 *
		 * @param list<string> $tables None to begin with: it adds to the Library's own list.
		 */
		$skipped = array_merge( $skipped, (array) apply_filters( 'free_library_stored_file_search_skips', array() ) );

		$tables = array();
		$listed = Free_Library_Stored_Files_Table::rows( "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE <> 'VIEW' AND TABLE_NAME LIKE %s ORDER BY TABLE_NAME", $wpdb->esc_like( $prefix ) . '%' );
		foreach ( $listed as $row ) {
			$table = (string) $row['name'];
			if ( 0 !== strpos( $table, $prefix ) || in_array( $table, $skipped, true )
				|| 0 === stripos( $table, $prefix . 'actionscheduler_' ) || 0 === stripos( $table, $prefix . 'wf' )
				// The other sites of a network.
				|| ( $multisite && 1 === preg_match( '/^[0-9]+_/', substr( $table, strlen( $prefix ) ) ) ) ) {
				continue;
			}
			$tables[] = $table;
		}
		if ( ! $tables ) {
			// A WordPress database always has some.
			throw new RuntimeException( 'The tables of the database could not be listed.' );
		}
		return $tables;
	}

	/**
	 * The text columns of a table, and its primary key.
	 *
	 * @param string $table Table.
	 * @return array{text:list<string>,key:array<string,string>} The kind of each key column: `number`, `bytes` or `text`.
	 */
	public static function columns( string $table ): array {
		$columns = array(
			'text' => array(),
			'key'  => array(),
		);
		foreach ( Free_Library_Stored_Files_Table::rows( 'SHOW COLUMNS FROM %i', $table ) as $column ) {
			$name = (string) $column['Field'];
			$type = strtolower( (string) $column['Type'] );
			if ( 1 === preg_match( '/char|text|json|blob|binary/', $type ) ) {
				$columns['text'][] = $name;
			}
			if ( 'PRI' === $column['Key'] ) {
				if ( 1 === preg_match( '/^[a-z]*int/', $type ) ) {
					$columns['key'][ $name ] = 'number';
				} else {
					$columns['key'][ $name ] = 1 === preg_match( '/binary|blob/', $type ) ? 'bytes' : 'text';
				}
			}
		}
		return $columns;
	}

	/**
	 * Which files are named in the next rows of a table.
	 *
	 * A table with a primary key is read a chunk at a time after the last key.
	 * One without is read whole at once, in one view of it: counted rows could
	 * slip past when others are removed meanwhile.
	 *
	 * @param string                  $table Table.
	 * @param list<string|int>|null   $after Key of the last row read, or null at the start.
	 * @param array<string,list<int>> $words Files by the word their name is looked up with.
	 * @return array{found:list<int>,after:list<string|int>|null} `after` is null when the table is read.
	 * @throws RuntimeException When the table could not be read.
	 */
	public static function chunk( string $table, ?array $after, array $words ): array {
		$columns = self::columns( $table );
		$found   = array();
		if ( ! $columns['text'] || ! $words ) {
			return array(
				'found' => array(),
				'after' => null,
			);
		}
		list( $where, $args ) = self::condition( $table, $columns['text'], $words );
		$selected             = array_values( array_unique( array_merge( $columns['text'], array_keys( $columns['key'] ) ) ) );
		$select               = 'SELECT ' . implode( ', ', array_fill( 0, count( $selected ), '%i' ) ) . ' FROM %i WHERE ' . $where;
		$args                 = array_merge( $selected, array( $table ), $args );

		if ( ! $columns['key'] ) {
			Free_Library_Stored_Files_Table::together(
				static function () use ( &$found, $select, $args, $columns, $words ): void {
					$offset = 0;
					do {
						$rows   = Free_Library_Stored_Files_Table::rows( $select . ' LIMIT %d OFFSET %d', ...array_merge( $args, array( self::CHUNK, $offset ) ) );
						$found += self::named( $rows, $columns['text'], $words );
						$offset += self::CHUNK;
					} while ( count( $rows ) === self::CHUNK );
				}
			);
			return array(
				'found' => array_keys( $found ),
				'after' => null,
			);
		}

		$names = array_keys( $columns['key'] );
		if ( null !== $after ) {
			$later = array();
			foreach ( $names as $index => $name ) {
				$all = array();
				for ( $before = 0; $before <= $index; $before++ ) {
					$kind = $columns['key'][ $names[ $before ] ];
					$all[] = '%i ' . ( $before === $index ? '>' : '=' ) . ' ' . ( 'number' === $kind ? '%d' : ( 'bytes' === $kind ? 'UNHEX(%s)' : '%s' ) );
					array_push( $args, $names[ $before ], $after[ $before ] );
				}
				$later[] = '(' . implode( ' AND ', $all ) . ')';
			}
			$select .= ' AND (' . implode( ' OR ', $later ) . ')';
		}
		$order = implode( ', ', array_fill( 0, count( $names ), '%i' ) );
		$rows  = Free_Library_Stored_Files_Table::rows( $select . " ORDER BY {$order} LIMIT %d", ...array_merge( $args, $names, array( self::CHUNK ) ) );
		$next  = null;
		if ( count( $rows ) === self::CHUNK ) {
			$next = array();
			$last = end( $rows );
			foreach ( $columns['key'] as $name => $kind ) {
				$next[] = 'bytes' === $kind ? bin2hex( (string) $last[ $name ] ) : (string) $last[ $name ];
			}
		}
		return array(
			'found' => array_keys( self::named( $rows, $columns['text'], $words ) ),
			'after' => $next,
		);
	}

	/**
	 * The rows worth reading: those with a text as long as a name, and of the
	 * options neither the passing ones nor the Library's own notes of files.
	 *
	 * @param string                  $table Table.
	 * @param list<string>            $text  Text columns.
	 * @param array<string,list<int>> $words Words looked for.
	 * @return array{0:string,1:list<mixed>} Condition and its values.
	 */
	private static function condition( string $table, array $text, array $words ): array {
		global $wpdb;
		$shortest = 6;
		foreach ( array_keys( $words ) as $word ) {
			$shortest = min( $shortest, strlen( (string) $word ) );
		}
		$long = array();
		$args = array();
		foreach ( $text as $column ) {
			$long[] = 'LENGTH(%i) >= %d';
			array_push( $args, $column, $shortest );
		}
		$where = '(' . implode( ' OR ', $long ) . ')';
		if ( (string) $wpdb->options === $table ) {
			$where .= ' AND option_name NOT LIKE %s AND option_name NOT LIKE %s AND option_name NOT IN (%s, %s, %s)';
			array_push(
				$args,
				$wpdb->esc_like( '_transient_' ) . '%',
				$wpdb->esc_like( '_site_transient_' ) . '%',
				Free_Library_External_Media_Cleanup::QUEUE_OPTION,
				Free_Library_Stored_Files_Look::OPTION,
				Free_Library_Stored_Files_Deletion::OPTION
			);
		}
		return array( $where, $args );
	}

	/**
	 * The files these rows name.
	 *
	 * @param list<array<string,mixed>> $rows  Rows.
	 * @param list<string>              $text  Text columns.
	 * @param array<string,list<int>>   $words Words looked for.
	 * @return array<int,true> Files as keys.
	 */
	private static function named( array $rows, array $text, array $words ): array {
		$found = array();
		foreach ( $rows as $row ) {
			foreach ( $text as $column ) {
				$value = (string) ( $row[ $column ] ?? '' );
				if ( '' === $value ) {
					continue;
				}
				foreach ( self::forms( $value ) as $form ) {
					$length = strlen( $form );
					for ( $from = 0; $from < $length; $from += self::SLICE - self::OVERLAP ) {
						foreach ( self::words( $length > self::SLICE ? substr( $form, $from, self::SLICE ) : $form ) as $word ) {
							foreach ( $words[ $word ] ?? array() as $id ) {
								$found[ $id ] = true;
							}
						}
						if ( $length <= self::SLICE ) {
							break;
						}
					}
				}
			}
		}
		return $found;
	}

	/**
	 * A text as it stands and with what JSON, HTML and addresses escape undone,
	 * both without regard to case.
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	private static function forms( string $text ): array {
		$plain = $text;
		if ( false !== strpos( $plain, '\\' ) ) {
			// JSON inside JSON has more than one backslash.
			$plain = (string) preg_replace( '#\\\\+/#', '/', $plain );
			$plain = (string) preg_replace_callback(
				'/(?:\\\\+u[0-9a-fA-F]{4})+/',
				static function ( array $found ): string {
					$decoded = json_decode( '"' . preg_replace( '/\\\\+u/', '\\u', $found[0] ) . '"' );
					return is_string( $decoded ) ? $decoded : $found[0];
				},
				$plain
			);
		}
		if ( false !== strpos( $plain, '&' ) ) {
			$plain = html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		if ( false !== strpos( $plain, '%' ) ) {
			$plain = rawurldecode( $plain );
		}
		$forms = array( self::lower( $text ) );
		if ( $plain !== $text ) {
			$forms[] = self::lower( $plain );
		}
		return $forms;
	}

	/**
	 * Lower case, in valid UTF-8 whatever came in.
	 *
	 * @param string $text Text.
	 */
	private static function lower( string $text ): string {
		return mb_strtolower( 1 === preg_match( '//u', $text ) ? $text : mb_scrub( $text, 'UTF-8' ), 'UTF-8' );
	}

	/**
	 * The words of a lower-case text. Dots, dashes and underscores at their ends
	 * belong to the sentence around them as often as to a name.
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	private static function words( string $text ): array {
		$words = array();
		// A slice may begin or end inside a character.
		foreach ( (array) preg_split( self::BETWEEN, mb_scrub( $text, 'UTF-8' ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$words[] = trim( (string) $word, '._-' );
			// Scripts written without spaces run into a name.
			if ( 1 === preg_match( '/[^\x00-\x7f]/', (string) $word ) ) {
				foreach ( (array) preg_split( '/[^a-z0-9._\-]+/', (string) $word, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
					$words[] = trim( (string) $part, '._-' );
				}
			}
		}
		return $words;
	}

	/**
	 * The words a name is looked up with: its last one, which is the part after
	 * the last space or bracket.
	 *
	 * @param string $name File name or Drive id.
	 * @return list<string> None for a name that cannot be searched for.
	 */
	public static function lookups( string $name ): array {
		$lookups = array();
		foreach ( self::forms( $name ) as $form ) {
			$words = array_values( array_filter( (array) preg_split( self::BETWEEN, $form, -1, PREG_SPLIT_NO_EMPTY ) ) );
			$last  = $words ? trim( (string) end( $words ), '._-' ) : '';
			if ( '' !== $last ) {
				$lookups[ $last ] = $last;
			}
		}
		return array_values( array_map( 'strval', $lookups ) );
	}
}

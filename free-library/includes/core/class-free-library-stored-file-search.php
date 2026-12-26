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
 * which only keeps a file; a name that several files have, and that plainly stands
 * in the folder of another one, is left to that one. Every read fails loudly: a table that looked empty
 * because it could not be read would let its files go.
 *
 * @phpstan-type Wanted array{id:int,name:string,folder:string}
 */
final class Free_Library_Stored_File_Search {
	/** Rows read at once, and bytes unless a single row has more. */
	const CHUNK = 1000;
	const BYTES = 8388608;
	/** Wordfence's tables that note files and visits. */
	const NOTES = array( 'wfconfig', 'wffilechanges', 'wffilemods', 'wfhits', 'wfissues', 'wfknownfilelist', 'wfpendingissues', 'wfstatus' );
	/** A long text is cut into words a slice at a time; a slice overlaps the next by more than a name is long. */
	const SLICE   = 262144;
	const OVERLAP = 1024;
	/** What is no part of a word. */
	const BETWEEN = '/[^\p{L}\p{M}\p{N}._\-]+/u';
	/** What ends the name of a folder, read backwards from its slash. */
	const AROUND = "/\\\"'<>()[]{}=,;:|?&# \t\r\n";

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
		// The origins say what a file was called when it came, which is often what it is called still.
		foreach ( array_merge( array( 'stored_files', 'stored_file_uses', 'origins' ), array_keys( Free_Library_Stored_File_Uses::TABLES ) ) as $name ) {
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
				|| 0 === stripos( $table, $prefix . 'actionscheduler_' ) || in_array( strtolower( substr( $table, strlen( $prefix ) ) ), self::NOTES, true )
				// These name the files in the sources, which often have the names of their copies.
				|| 0 === strpos( $table, $prefix . 'free_library_source_' )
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
	 * @return array{text:list<string>,key:array<string,string>} The placeholder for a value of each key column. No key when
	 *                                                           one of its columns is of a type that may sort otherwise than
	 *                                                           it compares, such as ENUM.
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
					// Not %d: PHP has no whole numbers above 2^63.
					$columns['key'][ $name ] = false === strpos( $type, 'unsigned' ) ? 'CAST(%s AS SIGNED)' : 'CAST(%s AS UNSIGNED)';
				} elseif ( 1 === preg_match( '/binary|blob/', $type ) ) {
					$columns['key'][ $name ] = 'UNHEX(%s)';
				} else {
					$columns['key'][ $name ] = 1 === preg_match( '/char|text|^date|^decimal/', $type ) ? '%s' : '';
				}
			}
		}
		if ( in_array( '', $columns['key'], true ) ) {
			$columns['key'] = array();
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
	 * @param string                     $table Table.
	 * @param list<string>|null          $after Key of the last row read, or null at the start.
	 * @param array<string,list<Wanted>> $words Files by the word their name is looked up with.
	 * @return array{found:list<int>,after:list<string>|null} `after` is null when the table is read.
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

		if ( ! $columns['key'] ) {
			Free_Library_Stored_Files_Table::together(
				static function () use ( &$found, $table, $where, $args, $columns, $words ): void {
					$offset = 0;
					do {
						$read   = self::rows( $table, $columns['text'], $where, $args, $offset );
						$found += self::named( $read['rows'], $columns['text'], $words );
						$offset += count( $read['rows'] );
					} while ( ! $read['last'] );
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
					$all[] = '%i ' . ( $before === $index ? '>' : '=' ) . ' ' . $columns['key'][ $names[ $before ] ];
					array_push( $args, $names[ $before ], $after[ $before ] );
				}
				$later[] = '(' . implode( ' AND ', $all ) . ')';
			}
			$where .= ' AND (' . implode( ' OR ', $later ) . ')';
		}
		$where .= ' ORDER BY ' . implode( ', ', array_fill( 0, count( $names ), '%i' ) );
		$read   = self::rows( $table, array_values( array_unique( array_merge( $columns['text'], $names ) ) ), $where, array_merge( $args, $names ) );
		$last   = end( $read['rows'] );
		if ( ! $read['last'] && false !== $last ) {
			$after = array();
			foreach ( $columns['key'] as $name => $placeholder ) {
				$after[] = 'UNHEX(%s)' === $placeholder ? bin2hex( (string) $last[ $name ] ) : (string) $last[ $name ];
			}
		}
		return array(
			'found' => array_keys( self::named( $read['rows'], $columns['text'], $words ) ),
			'after' => $read['last'] ? null : $after,
		);
	}

	/**
	 * Read the next rows, fewer when they are large, so that a table of long
	 * texts does not fill the memory.
	 *
	 * @param string       $table   Table.
	 * @param list<string> $columns Columns.
	 * @param string       $where   Condition and order.
	 * @param list<mixed>  $args    Values of the condition.
	 * @param int          $offset  Rows to pass over.
	 * @return array{rows:list<array<string,mixed>>,last:bool} `last` when no row follows.
	 */
	private static function rows( string $table, array $columns, string $where, array $args, int $offset = 0 ): array {
		$count = count( $columns );
		$sizes = Free_Library_Stored_Files_Table::rows(
			'SELECT ' . implode( ' + ', array_fill( 0, $count, 'COALESCE(LENGTH(%i), 0)' ) ) . " AS bytes FROM %i WHERE {$where} LIMIT %d OFFSET %d",
			...array_merge( $columns, array( $table ), $args, array( self::CHUNK, $offset ) )
		);
		$take  = self::CHUNK;
		$bytes = 0;
		foreach ( $sizes as $index => $size ) {
			$bytes += (int) $size['bytes'];
			if ( $bytes > self::BYTES ) {
				$take = max( 1, $index );
				break;
			}
		}
		$rows = Free_Library_Stored_Files_Table::rows(
			'SELECT ' . implode( ', ', array_fill( 0, $count, '%i' ) ) . " FROM %i WHERE {$where} LIMIT %d OFFSET %d",
			...array_merge( $columns, array( $table ), $args, array( $take, $offset ) )
		);
		return array(
			'rows' => $rows,
			// Rows can come and go between the two reads: only a chunk that was not cut short tells.
			'last' => self::CHUNK === $take && count( $rows ) < self::CHUNK,
		);
	}

	/**
	 * The rows worth reading: those with a text as long as a name, and of the
	 * options neither the passing ones nor the Library's own notes of files.
	 *
	 * @param string                     $table Table.
	 * @param list<string>               $text  Text columns.
	 * @param array<string,list<Wanted>> $words Words looked for.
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
	 * @param list<array<string,mixed>>  $rows  Rows.
	 * @param list<string>               $text  Text columns.
	 * @param array<string,list<Wanted>> $words Words looked for.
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
				$forms = self::forms( $value );
				foreach ( $forms as $index => $form ) {
					$length = strlen( $form );
					$hits   = array();
					for ( $from = 0; $from < $length; $from += self::SLICE - self::OVERLAP ) {
						foreach ( self::words( $length > self::SLICE ? substr( $form, $from, self::SLICE ) : $form ) as $word ) {
							if ( isset( $words[ $word ] ) ) {
								$hits[ $word ] = true;
							}
						}
						if ( $length <= self::SLICE ) {
							break;
						}
					}
					foreach ( array_keys( $hits ) as $word ) {
						foreach ( $words[ $word ] as $file ) {
							if ( ! isset( $found[ $file['id'] ] ) && self::means( $form, $file, count( $forms ) - 1 === $index ) ) {
								$found[ $file['id'] ] = true;
							}
						}
					}
				}
			}
		}
		return $found;
	}

	/**
	 * Whether a text that holds the name of a file may mean this file. Many files
	 * are called `cover.jpg`: where each of them stands in a folder of another
	 * name, the text means others. Whatever cannot be told counts.
	 *
	 * @param string $text  Text as `forms()` makes it.
	 * @param array  $file  File.
	 * @param bool   $plain Whether nothing in the text is escaped any more; the folders of a text as it stands are not judged.
	 * @phpstan-param Wanted $file
	 */
	private static function means( string $text, array $file, bool $plain ): bool {
		if ( '' === $file['folder'] ) {
			return true;
		}
		$met = false;
		for ( $at = strpos( $text, $file['name'] ); false !== $at; $at = strpos( $text, $file['name'], $at + 1 ) ) {
			$before = substr( $text, max( 0, $at - self::OVERLAP ), min( $at, self::OVERLAP ) );
			if ( 1 === preg_match( '/[a-z0-9]$/D', $before ) ) {
				// The end of a longer name.
				continue;
			}
			$met = true;
			if ( '/' !== substr( $before, -1 ) ) {
				return true;
			}
			if ( ! $plain ) {
				continue;
			}
			$before  = rtrim( $before, '/\\' );
			$length  = strcspn( strrev( $before ), self::AROUND );
			$folder  = $length > 0 ? substr( $before, -$length ) : '';
			$plainly = trim( self::skeleton( $folder ), '.' );
			// Nothing, an ellipsis, or something still escaped.
			if ( '' === $plainly || false !== strpos( $folder, '%' ) || self::skeleton( $folder ) === self::skeleton( $file['folder'] ) ) {
				return true;
			}
		}
		return ! $met;
	}

	/**
	 * The part of a name that is written in one way only: accents have several.
	 *
	 * @param string $name Name.
	 */
	private static function skeleton( string $name ): string {
		return (string) preg_replace( '/[^\x00-\x7f]+/', '', $name );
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
		// An address inside an address is escaped twice.
		for ( $round = 0; $round < 3; $round++ ) {
			$before = $plain;
			$plain  = self::unescaped( $plain );
			if ( $plain === $before ) {
				break;
			}
		}
		$forms = array( self::lower( $text ) );
		if ( $plain !== $text ) {
			$forms[] = self::lower( $plain );
		}
		return $forms;
	}

	/**
	 * Undo one layer of what JSON, HTML and addresses escape.
	 *
	 * @param string $text Text.
	 */
	private static function unescaped( string $text ): string {
		if ( false !== strpos( $text, '\\' ) ) {
			// JSON inside JSON has more than one backslash.
			$text = (string) preg_replace( '#\\\\+/#', '/', $text );
			$text = (string) preg_replace_callback(
				'/(?:\\\\+u[0-9a-fA-F]{4})+/',
				static function ( array $found ): string {
					$decoded = json_decode( '"' . preg_replace( '/\\\\+u/', '\\u', $found[0] ) . '"' );
					return is_string( $decoded ) ? $decoded : $found[0];
				},
				$text
			);
		}
		if ( false !== strpos( $text, '&' ) ) {
			$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return false === strpos( $text, '%' ) ? $text : rawurldecode( $text );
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
	 * A file and the words it is looked up with: the last word of its name, which
	 * is the part after the last space or bracket.
	 *
	 * @param int    $id     File.
	 * @param string $name   File name or Drive id.
	 * @param string $folder Name of the folder it is in, when other files have the same name.
	 * @return array<string,Wanted> By word; none for a name that cannot be searched for.
	 */
	public static function wanted( int $id, string $name, string $folder = '' ): array {
		if ( strcspn( $folder, self::AROUND ) < strlen( $folder ) ) {
			// Its beginning could not be told from the text before it.
			$folder = '';
		}
		$wanted = array();
		foreach ( self::forms( $name ) as $form ) {
			$words = array_values( array_filter( (array) preg_split( self::BETWEEN, $form, -1, PREG_SPLIT_NO_EMPTY ) ) );
			$last  = $words ? trim( (string) end( $words ), '._-' ) : '';
			if ( '' !== $last ) {
				$wanted[ $last ] = array(
					'id'     => $id,
					'name'   => $form,
					'folder' => self::lower( $folder ),
				);
			}
		}
		return $wanted;
	}
}

<?php
/**
 * What a contents entry is, and where else the same work stands (ADR-0208).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Facts that stand beside a contents list, one row for an entry of one version.
 * The stored list is read here and never written. A work is only a number that
 * two or more entries share.
 *
 * Whoever changes a work holds the list rows of every version with a member of
 * it, taken in ascending order of version ID. Holding the row of one member
 * version is therefore enough to keep such a change away, which is what
 * publication and deletion rely on.
 *
 * @phpstan-type Fact array{version:int,entry:string,genre:string,work:int|null}
 * @phpstan-type Change array{id:string,genre:string|null,link:bool,same_as:array{version_id:int,entry_id:string}|null}
 */
final class Free_Library_Contributions {
	// "poem" covers hymns; "section" is a heading or an administrative section.
	const GENRES = array( 'article', 'paper', 'address', 'report', 'sermon', 'editorial', 'review', 'poem', 'section', 'other' );
	// Entries in one call.
	const MAX_ENTRIES = 500;
	// Other places named to a reader for one entry.
	const MAX_ALSO_IN = 5;
	// Times a change starts again because a work gained a member in the meantime.
	const ATTEMPTS = 3;

	/** Whether the table is there. */
	public static function exists(): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked in an upgrade and before a change.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Whether the present user may edit the list of a version. The routes of
	 * contents lists and a link to another version both ask here.
	 *
	 * @param Free_Library_Version_TOC_Service $tocs    Reader of item rows.
	 * @param mixed                            $version Version row.
	 * @return bool|WP_Error
	 */
	public static function may_edit_version( Free_Library_Version_TOC_Service $tocs, mixed $version ): bool|WP_Error {
		$item_id = (int) ( $version->item_id ?? 0 );
		if ( $item_id > 0 ) {
			$item = $tocs->get_item_record( $item_id );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			return $item && function_exists( 'free_library_user_can_edit_item' ) && free_library_user_can_edit_item( $item );
		}
		$actor = (int) get_current_user_id();
		if ( $actor > 0 && (int) ( $version->author_id ?? 0 ) === $actor ) {
			return true;
		}
		return function_exists( 'free_library_is_editor_or_admin' ) ? free_library_is_editor_or_admin() : ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) );
	}

	/**
	 * What is known about the entries of a version that the user may edit.
	 *
	 * @param int $version_id Version.
	 * @return array{version_id:int,entries:list<array<string,mixed>>}|WP_Error
	 */
	public function of_version( int $version_id ): array|WP_Error {
		try {
			$allowed = $this->admit( $version_id );
			return is_wp_error( $allowed ) ? $allowed : $this->answer( $version_id, array() );
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Say what entries are and which are printings of one work.
	 *
	 * @param int                    $version_id Version.
	 * @param array<array-key,mixed> $entries    As the route receives them.
	 * @param bool                   $dry_run    Answer as the change would, and write nothing.
	 * @return array{version_id:int,entries:list<array<string,mixed>>,changed:int,dry_run:bool}|WP_Error
	 */
	public function describe( int $version_id, array $entries, bool $dry_run ): array|WP_Error {
		try {
			$changes = $this->changes( $version_id, $entries );
			if ( is_wp_error( $changes ) ) {
				return $changes;
			}
			if ( ! self::exists() ) {
				return $this->unavailable();
			}
			$allowed = $this->admit( $version_id );
			$allowed = is_wp_error( $allowed ) ? $allowed : $this->check_targets( $changes );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			for ( $attempt = 1; $attempt <= self::ATTEMPTS; $attempt++ ) {
				// Read before the transaction, to know which lists to lock. A
				// read inside it would fix what later reads see before the locks.
				$seen = $this->concerned( $version_id, $changes, false );
				if ( is_wp_error( $seen ) ) {
					return $seen;
				}
				$versions = $this->versions_of( $version_id, $changes, $seen );
				$done     = $this->transaction(
					function () use ( $version_id, $changes, $versions, $dry_run ): array|WP_Error {
						return $this->apply( $version_id, $changes, $versions, $dry_run );
					},
					$dry_run
				);
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				if ( isset( $done['again'] ) ) {
					continue;
				}
				$answer = $this->answer( $version_id, $dry_run ? $done['after'] : array() );
				return is_wp_error( $answer ) ? $answer : $answer + array(
					'changed' => (int) $done['changed'],
					'dry_run' => $dry_run,
				);
			}
			return $this->busy();
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Drop the facts of entries that a publication left out. Runs inside the
	 * publication's transaction, which holds the list row of this version.
	 *
	 * @param int          $version_id    Version.
	 * @param list<string> $published_ids Entry IDs of the list as published now.
	 * @return true|WP_Error
	 */
	public function forget_missing( int $version_id, array $published_ids ): bool|WP_Error {
		return $this->forget( $version_id, $published_ids );
	}

	/**
	 * Drop everything about a version that is being deleted.
	 *
	 * @param int $version_id Version.
	 * @return true|WP_Error
	 */
	public function forget_version( int $version_id ): bool|WP_Error {
		global $wpdb;
		try {
			if ( ! self::exists() ) {
				return $this->errored() ? $this->failure() : true;
			}
			if ( true === Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $this->forget( $version_id, array() );
			}
			// Mostly nothing was said, and then no transaction is needed. The list is
			// gone, so nobody adds anything after this look.
			$said = $this->select( 'version_id = %d LIMIT 1', array( $version_id ), false );
			if ( is_wp_error( $said ) || array() === $said ) {
				return is_wp_error( $said ) ? $said : true;
			}
			$done = $this->transaction(
				function () use ( $version_id ): array|WP_Error {
					$locked = $this->lock_lists( array( $version_id ) );
					if ( is_wp_error( $locked ) ) {
						return $locked;
					}
					$forgotten = $this->forget( $version_id, array() );
					return is_wp_error( $forgotten ) ? $forgotten : array();
				},
				false
			);
			return is_wp_error( $done ) ? $done : true;
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Add to rows of the contents search what each entry is and where else the
	 * same work can be found, with a fixed number of queries for a page. A search
	 * still answers when this cannot be read.
	 *
	 * @param list<array<string,mixed>> $rows     Rows with version_id and id.
	 * @param string                    $language Language asked for the titles of items.
	 * @return list<array<string,mixed>> The rows, each with genre and also_in.
	 */
	public function beside( array $rows, string $language = '' ): array {
		global $wpdb;
		foreach ( $rows as &$row ) {
			$row['genre']   = '';
			$row['also_in'] = array();
		}
		unset( $row );
		if ( array() === $rows ) {
			return $rows;
		}
		$suppressed = $wpdb->suppress_errors( true );
		try {
			$pairs = array();
			foreach ( $rows as $row ) {
				$pairs[] = array( (int) $row['version_id'], (string) $row['id'] );
			}
			$facts = $this->by_pairs( $pairs, false );
			if ( is_wp_error( $facts ) ) {
				return $rows;
			}
			$works = array();
			foreach ( $rows as &$row ) {
				$key          = $this->key( (int) $row['version_id'], (string) $row['id'] );
				$row['genre'] = $facts[ $key ]['genre'] ?? '';
				if ( ! empty( $facts[ $key ]['work'] ) ) {
					$works[] = $facts[ $key ]['work'];
				}
			}
			unset( $row );
			if ( array() === $works ) {
				return $rows;
			}
			$members = $this->by_works( $works, false );
			if ( is_wp_error( $members ) ) {
				return $rows;
			}
			$printings = ( new Free_Library_Contents_Search() )->printings(
				array_values( array_map( static fn( array $fact ): array => array( $fact['version'], $fact['entry'] ), $members ) ),
				$language
			);
			if ( is_wp_error( $printings ) ) {
				return $rows;
			}
			foreach ( $rows as &$row ) {
				$own  = $this->key( (int) $row['version_id'], (string) $row['id'] );
				$work = $facts[ $own ]['work'] ?? null;
				if ( null === $work ) {
					continue;
				}
				foreach ( $printings as $printing ) {
					$key = $this->key( (int) $printing['version_id'], (string) $printing['id'] );
					if ( $key !== $own && ( $members[ $key ]['work'] ?? null ) === $work ) {
						$row['also_in'][] = $printing;
						if ( count( $row['also_in'] ) >= self::MAX_ALSO_IN ) {
							break;
						}
					}
				}
			}
			unset( $row );
			return $rows;
		} catch ( Throwable $error ) {
			return $rows;
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}
	}

	/**
	 * Read and check what is asked for.
	 *
	 * @param int                    $version_id Version.
	 * @param array<array-key,mixed> $entries    Raw entries.
	 * @return list<Change>|WP_Error
	 */
	private function changes( int $version_id, array $entries ): array|WP_Error {
		if ( $version_id < 1 || ! array_is_list( $entries ) || array() === $entries || count( $entries ) > self::MAX_ENTRIES ) {
			return $this->invalid( __( 'Give between 1 and 500 entries.', 'free-library' ) );
		}
		$changes = array();
		$named   = array();
		foreach ( $entries as $index => $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['id'] ) || ! is_string( $entry['id'] ) || '' === $entry['id'] || strlen( $entry['id'] ) > 64 ) {
				return $this->invalid( __( 'Every entry needs its ID.', 'free-library' ), $index );
			}
			$id = $entry['id'];
			if ( isset( $named[ $id ] ) ) {
				return $this->invalid( __( 'An entry is named twice.', 'free-library' ), $id );
			}
			$named[ $id ] = true;
			if ( array() !== array_diff( array_keys( $entry ), array( 'id', 'genre', 'same_as' ) ) ) {
				return $this->invalid( __( 'An entry has an unsupported field.', 'free-library' ), $id );
			}
			$genre = null;
			if ( array_key_exists( 'genre', $entry ) ) {
				$genre = $entry['genre'];
				if ( '' !== $genre && ! in_array( $genre, self::GENRES, true ) ) {
					return $this->invalid( __( 'That genre is not known.', 'free-library' ), $id );
				}
			}
			$same_as = $entry['same_as'] ?? null;
			if ( null !== $same_as ) {
				if ( ! is_array( $same_as ) || 2 !== count( $same_as )
					|| ! is_int( $same_as['version_id'] ?? null ) || $same_as['version_id'] < 1
					|| ! is_string( $same_as['entry_id'] ?? null ) || '' === $same_as['entry_id'] || strlen( $same_as['entry_id'] ) > 64 ) {
					return $this->invalid( __( 'same_as takes version_id and entry_id, or null.', 'free-library' ), $id );
				}
				$same_as = array(
					'version_id' => $same_as['version_id'],
					'entry_id'   => $same_as['entry_id'],
				);
			}
			$changes[] = array(
				'id'      => $id,
				'genre'   => $genre,
				'link'    => array_key_exists( 'same_as', $entry ),
				'same_as' => $same_as,
			);
			if ( null !== $same_as && $same_as['version_id'] === $version_id && $same_as['entry_id'] === $id ) {
				return $this->not_found( $id );
			}
		}
		return $changes;
	}

	/**
	 * Whether the user may change the list of a version, in a library that takes
	 * changes at the moment.
	 *
	 * @param int $version_id Version.
	 * @return bool|WP_Error
	 */
	private function may_change( int $version_id ): bool|WP_Error {
		$tocs    = new Free_Library_Version_TOC_Service();
		$version = $tocs->get_version_record( $version_id );
		if ( is_wp_error( $version ) ) {
			return 'toc_version_not_found' === $version->get_error_code() ? false : $version;
		}
		$allowed = self::may_edit_version( $tocs, $version );
		if ( true === $allowed && (int) ( $version->item_id ?? 0 ) > 0 && function_exists( 'free_library_assert_item_library_writable' ) ) {
			$writable = free_library_assert_item_library_writable( (int) $version->item_id );
			return is_wp_error( $writable ) ? $writable : true;
		}
		return $allowed;
	}

	/**
	 * The version itself, whoever calls. The routes have asked before.
	 *
	 * @param int $version_id Version.
	 * @return true|WP_Error
	 */
	private function admit( int $version_id ): bool|WP_Error {
		$allowed = $this->may_change( $version_id );
		return false === $allowed ? new WP_Error( 'toc_contributions_forbidden', __( 'You may not edit this table of contents.', 'free-library' ), array( 'status' => 403 ) ) : $allowed;
	}

	/**
	 * A link changes the other version too, so the user has to be able to edit
	 * it. One they may not edit answers like one that is not there.
	 *
	 * @param list<Change> $changes Checked changes.
	 * @return true|WP_Error
	 */
	private function check_targets( array $changes ): bool|WP_Error {
		$checked = array();
		foreach ( $changes as $change ) {
			$target = $change['same_as']['version_id'] ?? 0;
			if ( $target < 1 || isset( $checked[ $target ] ) ) {
				continue;
			}
			$allowed = $this->may_change( $target );
			if ( true !== $allowed ) {
				return false === $allowed ? $this->not_found( $change['id'] ) : $allowed;
			}
			$checked[ $target ] = true;
		}
		return true;
	}

	/**
	 * The facts that a change can touch: those of the entries named, of their
	 * targets, and of every member of their works.
	 *
	 * @param int          $version_id Version.
	 * @param list<Change> $changes    Checked changes.
	 * @param bool         $lock       Lock the rows.
	 * @return array<string,Fact>|WP_Error
	 */
	private function concerned( int $version_id, array $changes, bool $lock ): array|WP_Error {
		$pairs = array();
		foreach ( $changes as $change ) {
			$pairs[] = array( $version_id, $change['id'] );
			if ( null !== $change['same_as'] ) {
				$pairs[] = array( $change['same_as']['version_id'], $change['same_as']['entry_id'] );
			}
		}
		$facts = $this->by_pairs( $pairs, $lock );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$works   = array_filter( array_column( $facts, 'work' ) );
		$members = $works ? $this->by_works( $works, $lock ) : array();
		return is_wp_error( $members ) ? $members : $facts + $members;
	}

	/**
	 * The versions whose lists a change has to hold, in the order to take them.
	 *
	 * @param int                $version_id Version.
	 * @param list<Change>       $changes    Checked changes.
	 * @param array<string,Fact> $facts      What the change can touch.
	 * @return list<int>
	 */
	private function versions_of( int $version_id, array $changes, array $facts ): array {
		$versions = array( $version_id );
		foreach ( $changes as $change ) {
			if ( null !== $change['same_as'] ) {
				$versions[] = $change['same_as']['version_id'];
			}
		}
		$versions = array_values( array_unique( array_merge( $versions, array_column( $facts, 'version' ) ) ) );
		sort( $versions );
		return $versions;
	}

	/**
	 * The change itself, inside its transaction.
	 *
	 * @param int          $version_id Version.
	 * @param list<Change> $changes    Checked changes.
	 * @param list<int>    $versions   Versions to lock, ascending.
	 * @param bool         $dry_run    Write nothing.
	 * @return array<string,mixed>|WP_Error
	 */
	private function apply( int $version_id, array $changes, array $versions, bool $dry_run ): array|WP_Error {
		$lists = $this->lock_lists( $versions );
		if ( is_wp_error( $lists ) ) {
			return $lists;
		}
		$own = $this->entries_of( $lists[ $version_id ] ?? null );
		if ( is_wp_error( $own ) ) {
			return $own;
		}
		$targets = array();
		foreach ( $changes as $change ) {
			if ( ! isset( $own['draft'][ $change['id'] ] ) && ! isset( $own['published'][ $change['id'] ] ) ) {
				return new WP_Error(
					'toc_contribution_entry_not_found',
					__( 'The list has no entry with that ID. Read it again.', 'free-library' ),
					array(
						'status' => 409,
						'entry'  => $change['id'],
					)
				);
			}
			if ( null === $change['same_as'] ) {
				continue;
			}
			$target = $change['same_as']['version_id'];
			if ( ! isset( $targets[ $target ] ) ) {
				$targets[ $target ] = $this->entries_of( $lists[ $target ] ?? null );
				if ( is_wp_error( $targets[ $target ] ) ) {
					return $targets[ $target ];
				}
			}
			if ( ! isset( $targets[ $target ]['published'][ $change['same_as']['entry_id'] ] ) ) {
				return $this->not_found( $change['id'] );
			}
		}
		$before = $this->concerned( $version_id, $changes, true );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		if ( array() !== array_diff( $this->versions_of( $version_id, $changes, $before ), $versions ) ) {
			return array( 'again' => true );
		}

		$after = $before;
		$fresh = array(); // New work, not yet numbered => the key of its target.
		foreach ( $changes as $change ) {
			$key             = $this->key( $version_id, $change['id'] );
			$after[ $key ] ??= $this->blank( $version_id, $change['id'] );
			if ( null !== $change['genre'] ) {
				$after[ $key ]['genre'] = $change['genre'];
			}
			if ( ! $change['link'] ) {
				continue;
			}
			if ( null === $change['same_as'] ) {
				$after[ $key ]['work'] = null;
				continue;
			}
			$other             = $this->key( $change['same_as']['version_id'], $change['same_as']['entry_id'] );
			$after[ $other ] ??= $this->blank( $change['same_as']['version_id'], $change['same_as']['entry_id'] );

			$mine   = $after[ $key ]['work'];
			$theirs = $after[ $other ]['work'];
			if ( null === $mine && null === $theirs ) {
				$new                     = -1 - count( $fresh );
				$fresh[ $new ]           = $other;
				$after[ $key ]['work']   = $new;
				$after[ $other ]['work'] = $new;
			} elseif ( null === $mine ) {
				$after[ $key ]['work'] = $theirs;
			} elseif ( null === $theirs ) {
				$after[ $other ]['work'] = $mine;
			} elseif ( $mine !== $theirs ) {
				foreach ( $after as &$fact ) {
					if ( $fact['work'] === $mine ) {
						$fact['work'] = $theirs;
					}
				}
				unset( $fact );
			}
		}
		// A work with one member left is none.
		$sizes = array_count_values( array_filter( array_column( $after, 'work' ) ) );
		foreach ( $after as &$fact ) {
			if ( null !== $fact['work'] && $sizes[ $fact['work'] ] < 2 ) {
				$fact['work'] = null;
			}
		}
		unset( $fact );

		$changed = 0;
		foreach ( $changes as $change ) {
			$key = $this->key( $version_id, $change['id'] );
			if ( $this->picture( $before, $key ) !== $this->picture( $after, $key ) ) {
				++$changed;
			}
		}
		if ( ! $dry_run ) {
			$written = $this->write( $before, $after, $fresh );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
		}
		return array(
			'after'   => $after,
			'changed' => $changed,
		);
	}

	/**
	 * What a user would see of one entry, to tell whether it changed.
	 *
	 * @param array<string,Fact> $facts Facts.
	 * @param string             $key   Entry.
	 * @return array{0:string,1:list<string>}
	 */
	private function picture( array $facts, string $key ): array {
		$fact   = $facts[ $key ] ?? null;
		$others = array();
		foreach ( $facts as $other => $candidate ) {
			if ( $other !== $key && ! empty( $fact['work'] ) && $candidate['work'] === $fact['work'] ) {
				$others[] = $other;
			}
		}
		sort( $others );
		return array( $fact['genre'] ?? '', $others );
	}

	/**
	 * Store the difference between two states.
	 *
	 * @param array<string,Fact> $before Rows as locked.
	 * @param array<string,Fact> $after  Rows as wanted.
	 * @param array<int,string>  $fresh  New work, not yet numbered => the key of its target.
	 * @return true|WP_Error
	 */
	private function write( array $before, array $after, array $fresh ): bool|WP_Error {
		$stored  = $before;
		$numbers = array();
		foreach ( $fresh as $placeholder => $key ) {
			if ( ! in_array( $placeholder, array_column( $after, 'work' ), true ) ) {
				continue;
			}
			$number = $this->new_work( $after[ $key ], $stored[ $key ] ?? null, $numbers );
			if ( is_wp_error( $number ) ) {
				return $number;
			}
			$numbers[] = $number;
			// A row that was there before has kept its genre.
			$stored[ $key ] = array_merge(
				$after[ $key ],
				array(
					'genre' => $stored[ $key ]['genre'] ?? $after[ $key ]['genre'],
					'work'  => null,
				)
			);
			foreach ( $after as &$fact ) {
				if ( $fact['work'] === $placeholder ) {
					$fact['work'] = $number;
				}
			}
			unset( $fact );
		}
		ksort( $after, SORT_STRING );
		foreach ( $after as $key => $fact ) {
			$written = $this->store( $fact, $stored[ $key ] ?? null );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
		}
		return true;
	}

	/**
	 * A number for a new work: the row ID of the target. An entry that once
	 * started a work and left it has a row ID that the others still carry; its
	 * row is then written afresh, for a number nobody has had.
	 *
	 * @param Fact      $target  Target as wanted.
	 * @param Fact|null $stored  Its row as it stands.
	 * @param list<int> $numbers Numbers given in this change, which no row carries yet.
	 * @return int|WP_Error
	 */
	private function new_work( array $target, ?array $stored, array $numbers ): int|WP_Error {
		global $wpdb;
		$row  = array_merge( $target, array( 'work' => null ) );
		$done = null === $stored ? $this->insert( $row ) : true;
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$id = $this->row_id( $row );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A locking read of the plugin's own table.
		$taken = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM %i WHERE work_id = %d LIMIT 1 FOR UPDATE', self::table(), $id ) );
		if ( ! is_array( $taken ) || $this->errored() ) {
			return $this->failure();
		}
		if ( array() === $taken && ! in_array( $id, $numbers, true ) ) {
			return $id;
		}
		$done = $this->remove( $row );
		$done = is_wp_error( $done ) ? $done : $this->insert( $row );
		return is_wp_error( $done ) ? $done : $this->row_id( $row );
	}

	/**
	 * Bring one row in line. A row that says nothing is deleted.
	 *
	 * @param Fact      $fact   As wanted.
	 * @param Fact|null $stored As it stands.
	 * @return true|WP_Error
	 */
	private function store( array $fact, ?array $stored ): bool|WP_Error {
		global $wpdb;
		if ( '' === $fact['genre'] && null === $fact['work'] ) {
			return null === $stored ? true : $this->remove( $fact );
		}
		if ( null === $stored ) {
			return $this->insert( $fact );
		}
		if ( $stored === $fact ) {
			return true;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$updated = $wpdb->update(
			self::table(),
			array(
				'genre'         => $fact['genre'],
				'work_id'       => $fact['work'],
				'date_modified' => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'version_id'   => $fact['version'],
				'toc_entry_id' => $fact['entry'],
			)
		);
		return false === $updated || $this->errored() ? $this->failure() : true;
	}

	/**
	 * Add a row.
	 *
	 * @param Fact $fact Row.
	 * @return true|WP_Error
	 */
	private function insert( array $fact ): bool|WP_Error {
		global $wpdb;
		$now              = gmdate( 'Y-m-d H:i:s' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table.
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'version_id'    => $fact['version'],
				'toc_entry_id'  => $fact['entry'],
				'genre'         => $fact['genre'],
				'work_id'       => $fact['work'],
				'date_created'  => $now,
				'date_modified' => $now,
			)
		);
		return 1 !== $inserted || $this->errored() ? $this->failure() : true;
	}

	/**
	 * Delete a row.
	 *
	 * @param Fact $fact Row.
	 * @return true|WP_Error
	 */
	private function remove( array $fact ): bool|WP_Error {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$deleted = $wpdb->delete(
			self::table(),
			array(
				'version_id'   => $fact['version'],
				'toc_entry_id' => $fact['entry'],
			)
		);
		return false === $deleted || $this->errored() ? $this->failure() : true;
	}

	/**
	 * The ID of a stored row.
	 *
	 * @param Fact $fact Row.
	 * @return int|WP_Error
	 */
	private function row_id( array $fact ): int|WP_Error {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE version_id = %d AND toc_entry_id = %s', self::table(), $fact['version'], $fact['entry'] ) );
		return $id < 1 || $this->errored() ? $this->failure() : $id;
	}

	/**
	 * Delete the rows of a version whose entry is not kept, and dissolve the
	 * works that this leaves with one member.
	 *
	 * @param int          $version_id Version.
	 * @param list<string> $keep       Entry IDs to keep.
	 * @return true|WP_Error
	 */
	private function forget( int $version_id, array $keep ): bool|WP_Error {
		global $wpdb;
		try {
			if ( ! self::exists() ) {
				return $this->errored() ? $this->failure() : true;
			}
			$facts = $this->select( 'version_id = %d', array( $version_id ), true );
			if ( is_wp_error( $facts ) ) {
				return $facts;
			}
			$keep  = array_fill_keys( $keep, true );
			$works = array();
			foreach ( $facts as $fact ) {
				if ( isset( $keep[ $fact['entry'] ] ) ) {
					continue;
				}
				$removed = $this->remove( $fact );
				if ( is_wp_error( $removed ) ) {
					return $removed;
				}
				if ( null !== $fact['work'] ) {
					$works[ $fact['work'] ] = true;
				}
			}
			foreach ( array_keys( $works ) as $work ) {
				$members = $this->by_works( array( $work ), true );
				if ( is_wp_error( $members ) ) {
					return $members;
				}
				if ( 1 !== count( $members ) ) {
					continue;
				}
				$last    = reset( $members );
				$written = $this->store( array_merge( $last, array( 'work' => null ) ), $last );
				if ( is_wp_error( $written ) ) {
					return $written;
				}
			}
			return true;
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * The facts of a version as the routes give them.
	 *
	 * @param int                $version_id Version.
	 * @param array<string,Fact> $overlay    Rows as a trial run would leave them.
	 * @return array{version_id:int,entries:list<array<string,mixed>>}|WP_Error
	 */
	private function answer( int $version_id, array $overlay ): array|WP_Error {
		global $wpdb;
		$facts = $this->select( 'version_id = %d', array( $version_id ), false );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$facts = array_merge( $facts, $overlay );
		$works = array();
		foreach ( $facts as $fact ) {
			if ( $fact['version'] === $version_id && $fact['work'] > 0 ) {
				$works[] = $fact['work'];
			}
		}
		$members = $works ? $this->by_works( $works, false ) : array();
		if ( is_wp_error( $members ) ) {
			return $members;
		}
		$facts = array_filter(
			array_merge( $facts, $members, $overlay ),
			static fn( array $fact ): bool => '' !== $fact['genre'] || null !== $fact['work']
		);
		ksort( $facts, SORT_STRING );

		$shared = array();
		foreach ( $facts as $key => $fact ) {
			if ( null !== $fact['work'] ) {
				$shared[ $fact['work'] ][] = $key;
			}
		}
		$versions = array( $version_id );
		foreach ( $facts as $fact ) {
			if ( $fact['version'] === $version_id && null !== $fact['work'] ) {
				foreach ( $shared[ $fact['work'] ] as $key ) {
					$versions[] = $facts[ $key ]['version'];
				}
			}
		}
		$versions = array_values( array_unique( $versions ) );
		$lists    = $this->read_lists( $versions, false );
		if ( is_wp_error( $lists ) ) {
			return $lists;
		}
		$own = $this->entries_of( $lists[ $version_id ] ?? null );
		if ( is_wp_error( $own ) ) {
			return $own;
		}

		$database         = Free_Library_Database::instance();
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- One placeholder for each version.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT v.id AS version_id, i.id, i.title, i.date_display, i.language_code FROM %i v INNER JOIN %i i ON i.id = v.item_id WHERE v.id IN (' . implode( ',', array_fill( 0, count( $versions ), '%d' ) ) . ')', array_merge( array( $database->get_table_name( 'item_versions' ), $database->get_table_name( 'items' ) ), $versions ) ) );
		if ( ! is_array( $rows ) || $this->errored() ) {
			return $this->failure();
		}
		$items = array();
		foreach ( $rows as $row ) {
			$items[ (int) $row->version_id ] = array(
				'id'            => (int) $row->id,
				'title'         => free_library_public_fallback_plain( (string) $row->title ),
				'date_display'  => free_library_public_fallback_plain( (string) $row->date_display ),
				'language_code' => (string) $row->language_code,
			);
		}

		$tocs    = new Free_Library_Version_TOC_Service();
		$allowed = array( $version_id => true );
		$read    = array( $version_id => $own );
		$entries = array();
		// In the order of the list, the draft's first.
		foreach ( array_keys( $own['draft'] + $own['published'] ) as $id ) {
			$fact = $facts[ $this->key( $version_id, (string) $id ) ] ?? null;
			if ( null === $fact ) {
				continue;
			}
			$same_as = array();
			$hidden  = 0;
			foreach ( null === $fact['work'] ? array() : $shared[ $fact['work'] ] as $key ) {
				$member = $facts[ $key ];
				$other  = $member['version'];
				if ( $other === $version_id && $member['entry'] === $fact['entry'] ) {
					continue;
				}
				if ( ! isset( $allowed[ $other ] ) ) {
					$version = $tocs->get_version_record( $other );
					if ( is_wp_error( $version ) && 'toc_version_not_found' !== $version->get_error_code() ) {
						return $version;
					}
					$may = is_wp_error( $version ) ? false : self::may_edit_version( $tocs, $version );
					if ( is_wp_error( $may ) ) {
						return $may;
					}
					$allowed[ $other ] = $may;
				}
				if ( ! $allowed[ $other ] || ! isset( $items[ $other ] ) ) {
					++$hidden;
					continue;
				}
				if ( ! isset( $read[ $other ] ) ) {
					$list           = $this->entries_of( $lists[ $other ] ?? null );
					$read[ $other ] = is_wp_error( $list ) ? array(
						'draft'     => array(),
						'published' => array(),
					) : $list;
				}
				$entry = $read[ $other ]['published'][ $member['entry'] ] ?? $read[ $other ]['draft'][ $member['entry'] ] ?? null;
				// One that left its list is dropped at the next publication.
				if ( null !== $entry ) {
					$same_as[] = array(
						'version_id' => $other,
						'entry_id'   => $member['entry'],
						'label'      => (string) $entry['label'],
						'item'       => $items[ $other ],
					);
				}
			}
			$entries[] = array(
				'id'             => (string) $id,
				'genre'          => $fact['genre'],
				'same_as'        => $same_as,
				'same_as_hidden' => $hidden,
			);
		}
		return array(
			'version_id' => $version_id,
			'entries'    => $entries,
		);
	}

	/**
	 * Lock the list rows of versions, in ascending order of version ID.
	 *
	 * @param list<int> $versions Versions.
	 * @return array<int,object>|WP_Error
	 */
	private function lock_lists( array $versions ): array|WP_Error {
		return $this->read_lists( $versions, true );
	}

	/**
	 * The list rows of versions.
	 *
	 * @param list<int> $versions Versions.
	 * @param bool      $lock     Lock them.
	 * @return array<int,object>|WP_Error By version ID.
	 */
	private function read_lists( array $versions, bool $lock ): array|WP_Error {
		global $wpdb;
		sort( $versions );
		$table            = (string) Free_Library_Database::instance()->get_table_name( 'version_tocs' );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- One placeholder for each version and a fixed suffix.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT version_id, draft_json, draft_content_hash, published_json, published_content_hash FROM %i WHERE version_id IN (' . implode( ',', array_fill( 0, count( $versions ), '%d' ) ) . ') ORDER BY version_id ASC' . ( $lock ? ' FOR UPDATE' : '' ), array_merge( array( $table ), $versions ) ) );
		if ( ! is_array( $rows ) || $this->errored() ) {
			return $this->failure();
		}
		$lists = array();
		foreach ( $rows as $row ) {
			$lists[ (int) $row->version_id ] = $row;
		}
		return $lists;
	}

	/**
	 * The entries of both states of one list, by ID.
	 *
	 * @param object|null $row List row.
	 * @return array{draft:array<string,array<string,mixed>>,published:array<string,array<string,mixed>>}|WP_Error
	 */
	private function entries_of( ?object $row ): array|WP_Error {
		$tocs    = new Free_Library_Version_TOC_Service();
		$entries = array(
			'draft'     => array(),
			'published' => array(),
		);
		foreach ( array_keys( $entries ) as $state ) {
			$json = (string) ( $row->{$state . '_json'} ?? '' );
			if ( '' === $json ) {
				continue;
			}
			$tree = $tocs->verify_stored_entries( $json, (string) ( $row->{$state . '_content_hash'} ?? '' ) );
			if ( null === $tree ) {
				return $this->unavailable();
			}
			$entries[ $state ] = $this->flatten( $tree );
		}
		return $entries;
	}

	/**
	 * Every entry of a tree by its ID, in the order of the list.
	 *
	 * @param array<int,array<string,mixed>> $tree Verified tree.
	 * @return array<string,array<string,mixed>>
	 */
	private function flatten( array $tree ): array {
		$entries = array();
		foreach ( $tree as $entry ) {
			$entries[ $entry['id'] ] = $entry;
			$entries                += $this->flatten( $entry['children'] );
		}
		return $entries;
	}

	/**
	 * Rows of named entries.
	 *
	 * @param list<array{0:int,1:string}> $pairs Version and entry ID.
	 * @param bool                        $lock  Lock them.
	 * @return array<string,Fact>|WP_Error
	 */
	private function by_pairs( array $pairs, bool $lock ): array|WP_Error {
		return $this->select(
			implode( ' OR ', array_fill( 0, count( $pairs ), '(version_id = %d AND toc_entry_id = %s)' ) ),
			array_merge( ...$pairs ),
			$lock
		);
	}

	/**
	 * Rows of the members of works.
	 *
	 * @param array<int> $works Work numbers.
	 * @param bool       $lock  Lock them.
	 * @return array<string,Fact>|WP_Error
	 */
	private function by_works( array $works, bool $lock ): array|WP_Error {
		$works = array_values( array_unique( $works ) );
		return $this->select( 'work_id IN (' . implode( ',', array_fill( 0, count( $works ), '%d' ) ) . ')', $works, $lock );
	}

	/**
	 * Read rows.
	 *
	 * @param string      $where  Fixed clause with placeholders.
	 * @param list<mixed> $values Their values.
	 * @param bool        $lock   Lock the rows, which also reads them as they are now.
	 * @return array<string,Fact>|WP_Error
	 */
	private function select( string $where, array $values, bool $lock ): array|WP_Error {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- Fixed clauses with typed placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT version_id, toc_entry_id, genre, work_id FROM %i WHERE {$where}" . ( $lock ? ' FOR UPDATE' : '' ), array_merge( array( self::table() ), $values ) ) );
		if ( ! is_array( $rows ) || $this->errored() ) {
			return $this->failure();
		}
		$facts = array();
		foreach ( $rows as $row ) {
			$facts[ $this->key( (int) $row->version_id, (string) $row->toc_entry_id ) ] = array(
				'version' => (int) $row->version_id,
				'entry'   => (string) $row->toc_entry_id,
				'genre'   => (string) $row->genre,
				'work'    => null === $row->work_id ? null : (int) $row->work_id,
			);
		}
		return $facts;
	}

	/**
	 * Run one change in a transaction of its own.
	 *
	 * @param callable():(array<string,mixed>|WP_Error) $change  The change.
	 * @param bool                                      $discard Roll back in the end.
	 * @return array<string,mixed>|WP_Error
	 */
	private function transaction( callable $change, bool $discard ): array|WP_Error {
		global $wpdb;
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return $this->unavailable();
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $this->unavailable();
		}
		$connection = Free_Library_Transaction_State::connection( $wpdb );
		$ended      = false;
		try {
			$result = $change();
			if ( is_wp_error( $result ) || $discard || isset( $result['again'] ) ) {
				return $result;
			}
			// A connection lost on the way has lost the transaction with it.
			if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $this->unavailable();
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
			if ( false === $wpdb->query( 'COMMIT' ) || $this->errored() ) {
				return $this->failure();
			}
			$ended = true;
			// Lost with the commit: it was repeated on another connection and saved nothing.
			return Free_Library_Transaction_State::connection( $wpdb ) === $connection ? $result : $this->unavailable();
		} finally {
			if ( ! $ended ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
				$wpdb->query( 'ROLLBACK' );
			}
		}
	}

	/**
	 * Whether the last statement failed.
	 *
	 * @phpstan-impure
	 */
	private function errored(): bool {
		global $wpdb;
		return '' !== (string) ( $wpdb->last_error ?? '' );
	}

	/**
	 * The answer for the database error of the last statement.
	 */
	private function failure(): WP_Error {
		global $wpdb;
		$message = (string) ( $wpdb->last_error ?? '' );
		return Free_Library_Transaction_State::is_contention( $message ) ? $this->busy() : $this->unavailable();
	}

	/** Somebody else is changing the same rows. */
	private function busy(): WP_Error {
		return new WP_Error( 'toc_contributions_busy', __( 'The entries are being changed by somebody else. Nothing was saved; try again.', 'free-library' ), array( 'status' => 503 ) );
	}

	/** The facts cannot be read or written. */
	private function unavailable(): WP_Error {
		return new WP_Error( 'toc_contributions_unavailable', __( 'What is known about the entries cannot be read or saved at the moment.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * A request that is not well formed.
	 *
	 * @param string          $message Why.
	 * @param int|string|null $entry   The entry, by its ID or its place.
	 */
	private function invalid( string $message, int|string|null $entry = null ): WP_Error {
		return new WP_Error(
			'toc_contributions_invalid',
			$message,
			array( 'status' => 400 ) + ( null === $entry ? array() : array( 'entry' => $entry ) )
		);
	}

	/**
	 * A target that is not there for this user.
	 *
	 * @param string $entry The entry that asked for it.
	 */
	private function not_found( string $entry ): WP_Error {
		return new WP_Error(
			'toc_contribution_target_not_found',
			__( 'The other entry was not found.', 'free-library' ),
			array(
				'status' => 404,
				'entry'  => $entry,
			)
		);
	}

	/**
	 * A row that says nothing yet.
	 *
	 * @param int    $version_id Version.
	 * @param string $entry      Entry ID.
	 * @return Fact
	 */
	private function blank( int $version_id, string $entry ): array {
		return array(
			'version' => $version_id,
			'entry'   => $entry,
			'genre'   => '',
			'work'    => null,
		);
	}

	/**
	 * What names an entry of a version.
	 *
	 * @param int    $version_id Version.
	 * @param string $entry      Entry ID.
	 */
	private function key( int $version_id, string $entry ): string {
		return $version_id . ':' . $entry;
	}

	/** The table of the facts. */
	private static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'version_toc_contributions' );
	}
}

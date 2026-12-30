<?php
/**
 * What is broken, odd or missing in the Library (ADR-0205).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
if ( ! class_exists( 'Free_Library_Bucket_Storage', false ) ) {
	require_once __DIR__ . '/class-free-library-bucket-storage.php';
}

/**
 * One pass over the items that the person looks after. It only reads: nothing is
 * repaired, marked or remembered. A read that fails is an error, never a clean
 * bill of health.
 */
final class Free_Library_Doctor {
	/** Group of every check and the editor step where it is put right, in the order they are listed. People have no step. */
	const CHECKS = array(
		'file_gone'         => array( 'broken', 'content' ),
		'no_file'           => array( 'broken', 'content' ),
		'file_waiting'      => array( 'broken', 'content' ),
		'contents_outdated' => array( 'broken', 'content' ),
		'file_year'         => array( 'odd', 'content' ),
		'same_number'       => array( 'odd', 'details' ),
		'same_person'       => array( 'odd', '' ),
		'odd_name'          => array( 'odd', '' ),
		'no_type'           => array( 'odd', 'type' ),
		'no_cover'          => array( 'missing', 'content' ),
		'no_description'    => array( 'missing', 'details' ),
		'no_date'           => array( 'missing', 'details' ),
		'no_language'       => array( 'missing', 'details' ),
		'nobody_named'      => array( 'missing', 'details' ),
		'no_publisher'      => array( 'missing', 'details' ),
		'no_number'         => array( 'missing', 'details' ),
		'no_contents'       => array( 'missing', 'content' ),
		'contents_draft'    => array( 'missing', 'content' ),
		'contents_names'    => array( 'missing', 'content' ),
		'unused_person'     => array( 'missing', '' ),
	);
	const PEOPLE = array( 'same_person', 'odd_name', 'unused_person' );
	// Checks that read the versions of an item, and those that read its contents lists.
	const FILES    = array( 'file_gone', 'no_file', 'file_waiting', 'file_year', 'contents_outdated', 'no_contents', 'contents_draft', 'contents_names' );
	const CONTENTS = array( 'contents_outdated', 'no_contents', 'contents_draft', 'contents_names' );
	// Items in one read and contents lists in one read, which are large.
	const ITEMS = 500;
	const LISTS = 50;
	// What is held of every item: what the checks, the edit check and the page address read. A description can be long, so it is read with its batch.
	const COLUMNS = 'id, parent_id, title, slug, status, visibility, author_id, is_recommendation, lms_mode, extra_data, date_display, language_code, publisher, part_detail_1, part_detail_2, thumbnail_path, og_image_path';
	// Files and names named in one row.
	const NAMED = 5;

	/**
	 * Seconds a pass may take.
	 *
	 * @var float
	 */
	private $seconds;

	/**
	 * When this pass ends, in seconds of the monotonic clock.
	 *
	 * @var float
	 */
	private $until = 0.0;

	/**
	 * Whether everything was looked at.
	 *
	 * @var bool
	 */
	private $complete = true;

	/**
	 * Every item of the Library by id, also those that are not looked at.
	 *
	 * @var array<int,object>
	 */
	private $items = array();

	/**
	 * Type term of an item by id.
	 *
	 * @var array<int,array{slug:string,name:string,archetype:string}>
	 */
	private $types = array();

	/**
	 * Findings about items: check, then item.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	private $found = array();

	/**
	 * Findings about people, by check.
	 *
	 * @var array<string,list<array<string,mixed>>>
	 */
	private $people = array();

	/**
	 * Items looked at and people looked at.
	 *
	 * @var array{items:int,people:int}
	 */
	private $looked = array(
		'items'  => 0,
		'people' => 0,
	);

	/**
	 * Compose the service.
	 *
	 * @param float $seconds Seconds a pass may take.
	 */
	public function __construct( float $seconds = 15.0 ) {
		$this->seconds = $seconds;
	}

	/**
	 * How much each check finds.
	 *
	 * @param int  $item   Item to stay at and below, or 0 for all.
	 * @param bool $drafts Whether drafts and pending items are looked at too.
	 * @return array<string,mixed>|WP_Error
	 */
	public function overview( int $item, bool $drafts ): array|WP_Error {
		$wanted = array_keys( self::CHECKS );
		if ( $item > 0 ) {
			$wanted = array_values( array_diff( $wanted, self::PEOPLE ) );
		}
		try {
			$looked = $this->look( $wanted, $item, $drafts );
			if ( is_wp_error( $looked ) ) {
				return $looked;
			}
			$checks = array();
			foreach ( $wanted as $check ) {
				$checks[] = array(
					'check' => $check,
					'group' => self::CHECKS[ $check ][0],
					'found' => count( in_array( $check, self::PEOPLE, true ) ? $this->people[ $check ] ?? array() : $this->found[ $check ] ?? array() ),
				);
			}
			return array(
				'looked_at'   => $this->looked,
				'complete'    => $this->complete,
				'files_as_of' => self::files_as_of(),
				'checks'      => $checks,
			);
		} catch ( RuntimeException $error ) {
			return self::unavailable();
		}
	}

	/**
	 * One page of what a check finds.
	 *
	 * @param string $check    One of the keys of CHECKS.
	 * @param int    $item     Item to stay at and below, or 0 for all.
	 * @param bool   $drafts   Whether drafts and pending items are looked at too.
	 * @param int    $page     Page, from 1.
	 * @param int    $per_page Rows in a page.
	 * @return array<string,mixed>|WP_Error
	 */
	public function findings( string $check, int $item, bool $drafts, int $page, int $per_page ): array|WP_Error {
		if ( ! isset( self::CHECKS[ $check ] ) || $page < 1 || $per_page < 1 ) {
			return new WP_Error( 'doctor_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
		}
		$of_people = in_array( $check, self::PEOPLE, true );
		try {
			// People are not part of an item, so nothing is read about them there.
			$looked = $this->look( $of_people && $item > 0 ? array() : array( $check ), $item, $drafts );
			if ( is_wp_error( $looked ) ) {
				return $looked;
			}
			$offset = ( $page - 1 ) * $per_page;
			if ( $of_people ) {
				$all  = $this->people[ $check ] ?? array();
				$rows = array_slice( $all, $offset, $per_page );
			} else {
				$all  = $this->found[ $check ] ?? array();
				$rows = $this->item_rows( $check, $all, $offset, $per_page );
			}
			return array(
				'check'       => $check,
				'group'       => self::CHECKS[ $check ][0],
				'total'       => count( $all ),
				'page'        => $page,
				'pages'       => (int) ceil( count( $all ) / $per_page ),
				'complete'    => $this->complete,
				'files_as_of' => self::files_as_of(),
				'rows'        => $rows,
			);
		} catch ( RuntimeException $error ) {
			return self::unavailable();
		}
	}

	/**
	 * Read once what the wanted checks need and judge it.
	 *
	 * @param list<string> $wanted Checks.
	 * @param int          $item   Item to stay at and below, or 0.
	 * @param bool         $drafts Whether drafts and pending items are looked at.
	 * @return true|WP_Error
	 * @throws RuntimeException When the database could not be read.
	 */
	private function look( array $wanted, int $item, bool $drafts ): bool|WP_Error {
		if ( ! free_library_is_editor_or_admin() ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to perform this action.', 'free-library' ), array( 'status' => 403 ) );
		}
		$this->until    = self::now() + $this->seconds;
		$this->complete = true;
		$this->found    = array();
		$this->people   = array();
		$this->looked   = array(
			'items'  => 0,
			'people' => 0,
		);

		$columns = self::columns();

		$this->items = array();
		if ( $item > 0 ) {
			// Read by itself first: the reading of all items may not reach it in time.
			foreach ( self::rows( "SELECT {$columns} FROM %i WHERE id = %d", self::table( 'items' ), $item ) as $row ) {
				$this->items[ $item ] = (object) $row;
			}
			if ( ! isset( $this->items[ $item ] ) || ! self::shown( $this->items[ $item ] ) || ! free_library_user_can_edit_item( $this->items[ $item ] ) ) {
				return new WP_Error( 'doctor_item_not_found', __( 'The item was not found.', 'free-library' ), array( 'status' => 404 ) );
			}
		}
		$this->read_items( $columns );
		$ids     = $this->chosen( $item, $drafts );
		$of_item = array_values( array_diff( $wanted, self::PEOPLE ) );
		if ( $of_item ) {
			$this->read_types();
			$this->judge_items( $of_item, $ids );
		}
		$of_people = array_values( array_intersect( $wanted, self::PEOPLE ) );
		if ( $of_people ) {
			if ( $this->out_of_time() ) {
				$this->complete = false;
			} else {
				$this->judge_people( $of_people );
			}
		}
		return true;
	}

	/**
	 * The columns read of an item.
	 *
	 * @throws RuntimeException When the database could not be read.
	 */
	private static function columns(): string {
		// Only an old installation still has the item's own video.
		return self::rows( 'SHOW COLUMNS FROM %i LIKE %s', self::table( 'items' ), 'youtube_id' ) ? self::COLUMNS . ', youtube_id' : self::COLUMNS;
	}

	/**
	 * Read every item, so that parents and children are known whole. When the
	 * time ends first, nothing is judged, as a part would mislead.
	 *
	 * @param string $columns Columns.
	 * @throws RuntimeException When the database could not be read.
	 */
	private function read_items( string $columns ): void {
		$after = 0;
		do {
			if ( $after > 0 && $this->out_of_time() ) {
				$this->complete = false;
				return;
			}
			$rows = self::rows( "SELECT {$columns} FROM %i WHERE id > %d ORDER BY id LIMIT %d", self::table( 'items' ), $after, self::ITEMS );
			foreach ( $rows as $row ) {
				$after                 = (int) $row['id'];
				$this->items[ $after ] = (object) $row;
			}
			$read = count( $rows );
		} while ( self::ITEMS === $read );
	}

	/**
	 * Read the type of every item.
	 *
	 * @throws RuntimeException When the database could not be read.
	 */
	private function read_types(): void {
		$this->types = array();
		$terms       = array();
		foreach ( self::rows(
			"SELECT r.item_id, t.term_id, t.slug, t.name, t.logical_archetype FROM %i r INNER JOIN %i t ON t.term_id = r.term_id WHERE t.taxonomy = 'type' ORDER BY t.term_id",
			self::table( 'term_relationships' ),
			self::table( 'terms' )
		) as $row ) {
			// One record for each type, which its items share.
			$term = $terms[ (int) $row['term_id'] ] ?? array(
				'slug'      => (string) $row['slug'],
				'name'      => Free_Library_Stored_Text::read( $row['name'] ),
				'archetype' => (string) ( $row['logical_archetype'] ?? '' ) === '' ? 'singular' : (string) $row['logical_archetype'],
			);

			$terms[ (int) $row['term_id'] ] = $term;

			$this->types[ (int) $row['item_id'] ] ??= $term;
		}
	}

	/**
	 * The items that are looked at.
	 *
	 * @param int  $item   Item to stay at and below, or 0.
	 * @param bool $drafts Whether drafts and pending items are looked at.
	 * @return list<int>
	 */
	private function chosen( int $item, bool $drafts ): array {
		$below = null;
		if ( $item > 0 ) {
			$children = array();
			foreach ( $this->items as $id => $row ) {
				$children[ (int) $row->parent_id ][] = $id;
			}
			$below = array( $item => true );
			$next  = array( $item );
			while ( $next ) {
				foreach ( $children[ array_pop( $next ) ] ?? array() as $child ) {
					if ( ! isset( $below[ $child ] ) ) {
						$below[ $child ] = true;
						$next[]          = $child;
					}
				}
			}
		}
		$statuses = $drafts ? array( 'publish', 'draft', 'pending' ) : array( 'publish' );
		$ids      = array();
		foreach ( $this->items as $id => $row ) {
			// The edit check also leaves out what a course owns and what nobody can say who owns.
			if ( ( null === $below || isset( $below[ $id ] ) ) && in_array( (string) $row->status, $statuses, true ) && self::shown( $row ) && free_library_user_can_edit_item( $row ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Whether an item may be named here. Members keep private files for
	 * themselves, so even an administrator does not see those of others.
	 *
	 * @param object $row Item.
	 */
	public static function shown( object $row ): bool {
		return 'trash' !== (string) $row->status
			&& ( 'private' !== (string) ( $row->visibility ?? '' ) || (int) ( $row->author_id ?? 0 ) === get_current_user_id() );
	}

	/**
	 * Judge the items, a batch at a time.
	 *
	 * @param list<string> $wanted Checks about items.
	 * @param list<int>    $ids    Items looked at.
	 * @throws RuntimeException When the database could not be read.
	 */
	private function judge_items( array $wanted, array $ids ): void {
		$files    = (bool) array_intersect( $wanted, self::FILES );
		$parents  = array();
		$numbers  = self::wants( $wanted, 'same_number' ) ? $this->same_numbers( $ids ) : array();
		$credited = self::wants( $wanted, 'nobody_named' ) ? $this->credited() : array();
		$gone     = self::wants( $wanted, 'file_gone' ) ? $this->gone_files() : array();
		$unlinked = self::wants( $wanted, 'file_gone' ) ? $this->lost_links() : array();
		if ( self::wants( $wanted, 'no_file' ) ) {
			foreach ( $this->items as $row ) {
				if ( 'trash' !== (string) $row->status ) {
					$parents[ (int) $row->parent_id ] = true;
				}
			}
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', (int) strtotime( current_time( 'mysql' ) . ' UTC' ) - DAY_IN_SECONDS );

		foreach ( array_chunk( $ids, self::ITEMS ) as $chunk ) {
			if ( $this->out_of_time() ) {
				$this->complete = false;
				return;
			}
			$silent   = self::wants( $wanted, 'no_description' ) ? $this->without_description( $chunk ) : array();
			$versions = $files ? $this->versions( $chunk ) : array();
			$lists    = array_intersect( $wanted, self::CONTENTS ) ? $this->lists( $versions ) : array();
			foreach ( $chunk as $id ) {
				$row  = $this->items[ $id ];
				$of   = $versions[ $id ] ?? array();
				$type = $this->types[ $id ] ?? array(
					'slug'      => '',
					'name'      => '',
					'archetype' => '',
				);
				++$this->looked['items'];
				if ( isset( $silent[ $id ] ) ) {
					$this->found['no_description'][ $id ] = array();
				}
				$this->judge_record( $wanted, $id, $row, $type, $credited );
				if ( isset( $numbers[ $id ] ) ) {
					$this->found['same_number'][ $id ] = $numbers[ $id ];
				}
				if ( $files ) {
					$this->judge_files( $wanted, $id, $row, $of, $cutoff, $gone, $unlinked, isset( $parents[ $id ] ) );
					$this->judge_contents( $wanted, $id, $type['slug'], $of, $lists );
				}
			}
			if ( self::wants( $wanted, 'contents_outdated' ) || self::wants( $wanted, 'contents_names' ) ) {
				$this->judge_lists( $wanted, $chunk, $versions, $lists );
			}
		}
	}

	/**
	 * The checks that need only the record of the item.
	 *
	 * @param list<string>                                    $wanted   Checks.
	 * @param int                                             $id       Item.
	 * @param object                                          $row      Its record.
	 * @param array{slug:string,name:string,archetype:string} $type     Its type.
	 * @param array<int,true>                                 $credited Items with somebody named.
	 */
	private function judge_record( array $wanted, int $id, object $row, array $type, array $credited ): void {
		$blank = static fn( string $column ): bool => '' === trim( (string) ( $row->$column ?? '' ) );
		$issue = 'periodical-issue' === $type['slug'];
		$found = array(
			'no_type'      => '' === $type['slug'],
			'no_cover'     => $blank( 'thumbnail_path' ) && $blank( 'og_image_path' ) && 'auxiliary' !== $type['archetype'],
			'no_date'      => $blank( 'date_display' ) && in_array( $type['archetype'], array( 'singular', 'unit' ), true ),
			'no_language'  => in_array( strtolower( trim( (string) ( $row->language_code ?? '' ) ) ), array( '', 'und' ), true ),
			'nobody_named' => ! isset( $credited[ $id ] ) && 'singular' === $type['archetype'],
			// An issue may rely on the publisher of its periodical.
			'no_publisher' => $blank( 'publisher' ) && ( in_array( $type['slug'], array( 'book', 'periodical' ), true )
				|| ( $issue && '' === trim( (string) ( $this->items[ (int) $row->parent_id ]->publisher ?? '' ) ) ) ),
			'no_number'    => $issue && $blank( 'part_detail_1' ) && $blank( 'part_detail_2' ),
		);
		foreach ( $found as $check => $is_found ) {
			if ( $is_found && self::wants( $wanted, $check ) ) {
				$this->found[ $check ][ $id ] = array();
			}
		}
	}

	/**
	 * The checks about the files of one item.
	 *
	 * @param list<string>                         $wanted       Checks.
	 * @param int                                  $id           Item.
	 * @param object                               $row          Its record.
	 * @param list<array<string,mixed>>            $versions     Its versions that are offered.
	 * @param string                               $cutoff       Site time before which a file has waited too long.
	 * @param array<int,list<array<string,mixed>>> $gone         Stored files that are missing, by version.
	 * @param array<int,true>                      $unlinked     Versions whose source link is missing.
	 * @param bool                                 $has_children Whether something is filed under the item.
	 */
	private function judge_files( array $wanted, int $id, object $row, array $versions, string $cutoff, array $gone, array $unlinked, bool $has_children ): void {
		$counted = array_values( array_filter( $versions, array( self::class, 'counts' ) ) );

		$youtube = strtolower( trim( (string) ( $row->youtube_id ?? '' ) ) );
		if ( self::wants( $wanted, 'no_file' ) && ! $counted && ! $has_children && empty( $row->is_recommendation ) && in_array( $youtube, array( '', '0', 'null', 'undefined' ), true ) ) {
			$this->found['no_file'][ $id ] = array();
		}

		$missing = array();
		foreach ( $counted as $version ) {
			$version_id = (int) $version['id'];
			foreach ( $gone[ $version_id ] ?? array() as $file ) {
				if ( (int) $file['owner_id'] === $id ) {
					$name      = (string) $file['name'];
					$name      = '' !== $name ? $name : (string) $version['original_filename'];
					$missing[] = array(
						'name'  => '' !== $name ? $name : wp_basename( (string) $file['file_key'] ),
						'where' => in_array( $file['storage'], array( 'google_drive', 'bucket' ), true ) ? Free_Library_Bucket_Storage::told( (string) $file['storage'] ) : 'server',
					);
				}
			}
			if ( isset( $unlinked[ $version_id ] ) ) {
				$missing[] = array(
					'name'  => (string) $version['original_filename'],
					'where' => 'source',
				);
			}
		}
		if ( $missing && self::wants( $wanted, 'file_gone' ) ) {
			$this->found['file_gone'][ $id ] = array(
				'files' => array_slice( $missing, 0, self::NAMED ),
				'count' => count( $missing ),
			);
		}

		$waiting = array();
		foreach ( $versions as $version ) {
			if ( in_array( $version['readiness_status'], array( 'pending', 'processing', 'failed' ), true ) && (string) $version['date_created'] < $cutoff ) {
				$waiting[] = array(
					'name'  => (string) $version['original_filename'],
					'where' => self::where( $version ),
					'state' => (string) $version['readiness_status'],
				);
			}
		}
		if ( $waiting && self::wants( $wanted, 'file_waiting' ) ) {
			$this->found['file_waiting'][ $id ] = array(
				'files' => array_slice( $waiting, 0, self::NAMED ),
				'count' => count( $waiting ),
			);
		}

		if ( self::wants( $wanted, 'file_year' ) ) {
			$this->judge_years( $id, $row, $counted );
		}
	}

	/**
	 * Whether a file name speaks of a year that nothing about the item is near.
	 *
	 * @param int                       $id      Item.
	 * @param object                    $row     Its record.
	 * @param list<array<string,mixed>> $counted Its counted versions.
	 */
	private function judge_years( int $id, object $row, array $counted ): void {
		$parent = $this->items[ (int) $row->parent_id ] ?? null;
		$texts  = array(
			Free_Library_Stored_Text::read( $row->title ),
			(string) ( $row->date_display ?? '' ),
			(string) ( $row->part_detail_1 ?? '' ),
			(string) ( $row->part_detail_2 ?? '' ),
			$parent && self::shown( $parent ) ? Free_Library_Stored_Text::read( $parent->title ) : '',
		);
		$own    = self::years( implode( "\n", $texts ), true );
		if ( ! $own ) {
			return;
		}
		foreach ( $counted as $version ) {
			$name   = (string) $version['original_filename'];
			$format = Free_Library_Document_Files::format_of( (string) $version['file_type'], $name );
			if ( 'main' !== $version['version_role'] || ! in_array( $format, array( 'pdf', 'epub' ), true ) ) {
				continue;
			}
			$years = self::years( $name, false );
			if ( ! $years ) {
				continue;
			}
			foreach ( $years as $year ) {
				foreach ( $own as $other ) {
					if ( abs( $year - $other ) <= 1 ) {
						continue 3;
					}
				}
			}
			$this->found['file_year'][ $id ] = array(
				'file'       => $name,
				'file_years' => $years,
				'item_years' => $own,
			);
			return;
		}
	}

	/**
	 * The years in a text: from 1500 to next year, with no digit beside them.
	 *
	 * @param string $text   Text.
	 * @param bool   $ranges Whether "1983-86" stands for every year between.
	 * @return list<int> Each once, in order.
	 */
	private static function years( string $text, bool $ranges ): array {
		$last  = (int) gmdate( 'Y' ) + 1;
		$years = array();
		preg_match_all( '/(?<![0-9])[0-9]{4}(?![0-9])/', $text, $single );
		foreach ( $single[0] as $year ) {
			$years[] = (int) $year;
		}
		if ( $ranges ) {
			// A date such as 1983-04-02 is no range, so nothing may follow the end.
			preg_match_all( '/(?<![0-9])([0-9]{4})\s*[-\x{2012}-\x{2015}]\s*([0-9]{4}|[0-9]{2})(?![0-9]|-[0-9])/u', $text, $spans, PREG_SET_ORDER );
			foreach ( $spans as list( , $from, $to ) ) {
				$from = (int) $from;
				if ( 2 === strlen( $to ) ) {
					// 1999-01 goes into the next century; 1983-04 is a month.
					$short = $from - $from % 100 + (int) $to;
					$to    = $short < $from && $from % 100 >= 90 ? $short + 100 : $short;
				}
				$to = (int) $to;
				if ( $from >= 1500 && $to > $from && $to <= $last && $to - $from <= 100 ) {
					$years = array_merge( $years, range( $from, $to ) );
				}
			}
		}
		$years = array_values( array_unique( array_filter( $years, static fn( int $year ): bool => $year >= 1500 && $year <= $last ) ) );
		sort( $years );
		return $years;
	}

	/**
	 * Whether a book or an issue has a file to list the contents of, and no list.
	 *
	 * @param list<string>                   $wanted   Checks.
	 * @param int                            $id       Item.
	 * @param string                         $type     Type slug.
	 * @param list<array<string,mixed>>      $versions Its versions that are offered.
	 * @param array<int,array<string,mixed>> $lists    Contents lists by version.
	 */
	private function judge_contents( array $wanted, int $id, string $type, array $versions, array $lists ): void {
		if ( ! in_array( $type, array( 'book', 'periodical-issue' ), true ) ) {
			return;
		}
		$files     = 0;
		$published = false;
		$draft     = false;
		foreach ( $versions as $version ) {
			if ( self::counts( $version ) && (int) $version['superseded_by'] < 1 && in_array( $version['version_role'], Free_Library_Document_Files::ROLES, true )
				&& in_array( Free_Library_Document_Files::format_of( (string) $version['file_type'], (string) $version['original_filename'] ), array( 'pdf', 'epub' ), true ) ) {
				++$files;
				$published = $published || ! empty( $lists[ (int) $version['id'] ]['published'] );
				$draft     = $draft || ! empty( $lists[ (int) $version['id'] ]['draft'] );
			}
		}
		$check = $draft ? 'contents_draft' : 'no_contents';
		if ( $files && ! $published && self::wants( $wanted, $check ) ) {
			$this->found[ $check ][ $id ] = array();
		}
	}

	/**
	 * Read the lists that items show, a few at a time, as they are large.
	 *
	 * @param list<string>                         $wanted   Checks.
	 * @param list<int>                            $ids      Items of the batch.
	 * @param array<int,list<array<string,mixed>>> $versions Offered versions by item.
	 * @param array<int,array<string,mixed>>       $lists    Contents lists by version.
	 * @throws RuntimeException When the database could not be read.
	 */
	private function judge_lists( array $wanted, array $ids, array $versions, array $lists ): void {
		$shown = array();
		foreach ( $ids as $id ) {
			$listed = array();
			foreach ( $versions[ $id ] ?? array() as $version ) {
				$list = $lists[ (int) $version['id'] ] ?? null;
				if ( ! empty( $list['published'] ) ) {
					$listed[] = $version + array( 'published_source_fingerprint' => $list['fingerprint'] );
				}
			}
			$language = (string) ( $this->items[ $id ]->language_code ?? '' );
			if ( ! free_library_order_toc_versions( $listed, $language ) ) {
				continue;
			}
			$fitting = free_library_first_fitting_toc_version( $listed, $language );
			if ( null !== $fitting ) {
				$shown[ (int) $fitting['id'] ] = $id;
			} elseif ( self::wants( $wanted, 'contents_outdated' ) ) {
				$this->found['contents_outdated'][ $id ] = array();
			}
		}
		$tocs = new Free_Library_Version_TOC_Service();
		foreach ( array_chunk( array_keys( $shown ), self::LISTS ) as $chunk ) {
			if ( $this->out_of_time() ) {
				$this->complete = false;
				return;
			}
			$marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$read  = array();
			foreach ( self::rows( "SELECT version_id, published_json, published_content_hash FROM %i WHERE version_id IN ({$marks})", self::table( 'version_tocs' ), ...$chunk ) as $row ) {
				$read[ (int) $row['version_id'] ] = $row;
			}
			foreach ( $chunk as $version_id ) {
				$id      = $shown[ $version_id ];
				$entries = $tocs->verify_stored_entries( (string) ( $read[ $version_id ]['published_json'] ?? '' ), (string) ( $read[ $version_id ]['published_content_hash'] ?? '' ) );
				if ( null === $entries ) {
					if ( self::wants( $wanted, 'contents_outdated' ) ) {
						$this->found['contents_outdated'][ $id ] = array();
					}
					continue;
				}
				$names = self::unlinked( $entries );
				if ( $names && self::wants( $wanted, 'contents_names' ) ) {
					$this->found['contents_names'][ $id ] = array(
						'names' => array_slice( $names, 0, self::NAMED ),
						'count' => count( $names ),
					);
				}
			}
		}
	}

	/**
	 * Names in a contents list that lead to no person.
	 *
	 * @param array<array-key,mixed> $entries Canonical entries.
	 * @return list<string> Each once.
	 */
	private static function unlinked( array $entries ): array {
		$names = array();
		$next  = array_reverse( $entries );
		while ( $next ) {
			$entry = (array) array_pop( $next );
			foreach ( (array) ( $entry['contributors'] ?? array() ) as $contributor ) {
				if ( empty( $contributor['author_id'] ) ) {
					$names[ (string) $contributor['name'] ] = (string) $contributor['name'];
				}
			}
			foreach ( array_reverse( (array) ( $entry['children'] ?? array() ) ) as $child ) {
				$next[] = $child;
			}
		}
		return array_values( $names );
	}

	/**
	 * Issues of one periodical with the same number.
	 *
	 * @param list<int> $ids Items looked at.
	 * @return array<int,array{number:string,others:list<array{id:int,title:string}>}>
	 */
	private function same_numbers( array $ids ): array {
		$groups = array();
		foreach ( $ids as $id ) {
			$row = $this->items[ $id ];
			if ( 'periodical-issue' !== ( $this->types[ $id ]['slug'] ?? '' ) || (int) $row->parent_id < 1 ) {
				continue;
			}
			$key = Free_Library_Issue_Number::key( (string) ( $row->part_detail_1 ?? '' ), (string) ( $row->part_detail_2 ?? '' ), (string) ( $row->date_display ?? '' ) );
			if ( '' !== $key ) {
				$groups[ (int) $row->parent_id . '|' . $key ][] = $id;
			}
		}
		$found = array();
		foreach ( $groups as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}
			$group = $this->by_title( $group );
			foreach ( $group as $id ) {
				$row          = $this->items[ $id ];
				$found[ $id ] = array(
					'number' => implode( ', ', array_filter( array( trim( (string) ( $row->part_detail_1 ?? '' ) ), trim( (string) ( $row->part_detail_2 ?? '' ) ) ), static fn( string $part ): bool => '' !== $part ) ),
					'others' => array_map(
						fn( int $other ): array => array(
							'id'    => $other,
							'title' => Free_Library_Stored_Text::read( $this->items[ $other ]->title ),
						),
						array_slice( array_values( array_diff( $group, array( $id ) ) ), 0, self::NAMED )
					),
				);
			}
		}
		return $found;
	}

	/**
	 * Which of these items have a description that says nothing.
	 *
	 * @param list<int> $ids Items.
	 * @return array<int,true>
	 * @throws RuntimeException When the database could not be read.
	 */
	private function without_description( array $ids ): array {
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$found = array();
		foreach ( self::rows( "SELECT id, description FROM %i WHERE id IN ({$marks})", self::table( 'items' ), ...$ids ) as $row ) {
			if ( self::is_blank_html( (string) ( $row['description'] ?? '' ) ) ) {
				$found[ (int) $row['id'] ] = true;
			}
		}
		return $found;
	}

	/**
	 * The offered versions of these items.
	 *
	 * @param list<int> $ids Items.
	 * @return array<int,list<array<string,mixed>>> By item.
	 * @throws RuntimeException When the database could not be read.
	 */
	private function versions( array $ids ): array {
		$marks      = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$offered    = Free_Library_Version_Withdrawal::sql_offered_predicate( 'v' );
		$superseded = free_library_toc_superseded_sql( 'v' );
		$found      = array();
		foreach ( self::rows(
			"SELECT v.id, v.item_id, v.source_type, v.source_value, v.source_hash, v.is_encrypted, v.file_type, v.original_filename, v.language_code, v.version_role, v.is_primary, v.readiness_status, v.date_created, {$superseded} AS superseded_by FROM %i v WHERE v.item_id IN ({$marks}) AND {$offered} ORDER BY v.id",
			self::table( 'item_versions' ),
			...$ids
		) as $row ) {
			$found[ (int) $row['item_id'] ][] = $row;
		}
		return $found;
	}

	/**
	 * Which versions have a contents list, without reading the lists.
	 *
	 * @param array<int,list<array<string,mixed>>> $versions Versions by item.
	 * @return array<int,array{published:bool,draft:bool,fingerprint:string}>
	 * @throws RuntimeException When the database could not be read.
	 */
	private function lists( array $versions ): array {
		$ids = array_map( 'intval', array_column( array_merge( array(), ...array_values( $versions ) ), 'id' ) );
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$found = array();
		foreach ( self::rows(
			"SELECT version_id, published_source_fingerprint, CASE WHEN published_json IS NOT NULL AND TRIM(published_json) NOT IN ('', '[]') THEN 1 ELSE 0 END AS published, CASE WHEN draft_json IS NOT NULL AND TRIM(draft_json) NOT IN ('', '[]') THEN 1 ELSE 0 END AS draft FROM %i WHERE version_id IN ({$marks})",
			self::table( 'version_tocs' ),
			...$ids
		) as $row ) {
			$found[ (int) $row['version_id'] ] = array(
				'published'   => (bool) (int) $row['published'],
				'draft'       => (bool) (int) $row['draft'],
				'fingerprint' => (string) $row['published_source_fingerprint'],
			);
		}
		return $found;
	}

	/**
	 * Items that name somebody.
	 *
	 * @return array<int,true>
	 * @throws RuntimeException When the database could not be read.
	 */
	private function credited(): array {
		$found = array();
		foreach ( self::rows( 'SELECT DISTINCT item_id FROM %i', self::table( 'item_author_relationships' ) ) as $row ) {
			$found[ (int) $row['item_id'] ] = true;
		}
		return $found;
	}

	/**
	 * Stored files of item versions that the last finished look did not find.
	 *
	 * @return array<int,list<array<string,mixed>>> By version.
	 * @throws RuntimeException When the database could not be read.
	 */
	private function gone_files(): array {
		// Without a finished look, what the rows say is not yet known to be so.
		if ( null === self::files_as_of() ) {
			return array();
		}
		$found = array();
		foreach ( self::rows(
			"SELECT u.version_id, u.owner_id, f.name, f.file_key, f.storage FROM %i f INNER JOIN %i u ON u.file_id = f.id WHERE f.state IN ('missing', 'binned') AND u.owner_type = 'item' AND u.role IN ('file', 'original') ORDER BY u.id",
			self::table( 'stored_files' ),
			self::table( 'stored_file_uses' )
		) as $row ) {
			$found[ (int) $row['version_id'] ][] = $row;
		}
		return $found;
	}

	/**
	 * Versions read in place from a source that no longer has the file.
	 *
	 * @return array<int,true>
	 * @throws RuntimeException When the database could not be read.
	 */
	private function lost_links(): array {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( null === $tables ) {
			throw new RuntimeException( 'The database could not be read.' );
		}
		// The tables of sources are only there where sources were set up.
		if ( ! self::rows( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tables['source_version_links'] ) ) ) {
			return array();
		}
		$found = array();
		// A copied file stays readable when its source loses it.
		foreach ( self::rows( "SELECT item_version_id FROM %i WHERE link_state = 'missing' AND link_mode = 'in_place'", $tables['source_version_links'] ) as $row ) {
			$found[ (int) $row['item_version_id'] ] = true;
		}
		return $found;
	}

	/**
	 * Judge the people of the Library.
	 *
	 * @param list<string> $wanted Checks about people.
	 * @throws RuntimeException When the database could not be read.
	 */
	private function judge_people( array $wanted ): void {
		$people = array();
		foreach ( self::rows( 'SELECT id, name, slug, author_type, entity_type, network_user_id, certainty FROM %i', self::table( 'authors' ) ) as $row ) {
			$row['name']                = Free_Library_Stored_Text::read( $row['name'] );
			$people[ (int) $row['id'] ] = $row + array(
				'others'  => array(),
				'items'   => array(),
				'entries' => array(),
				'listed'  => false,
			);
		}
		uasort(
			$people,
			static function ( array $one, array $other ): int {
				$order = strnatcasecmp( $one['name'], $other['name'] );
				return 0 !== $order ? $order : (int) $one['id'] <=> (int) $other['id'];
			}
		);
		// Whoever stands only on what somebody else keeps private is not told of, and not counted either (ADR-0226).
		$untold   = Free_Library_Own_Works::untold( get_current_user_id() );
		$kept     = array();
		$versions = array() === $untold ? array() : array_column( self::rows( 'SELECT id, item_id FROM %i', self::table( 'item_versions' ) ), 'item_id', 'id' );
		foreach ( self::rows( 'SELECT item_id, author_id FROM %i', self::table( 'item_author_relationships' ) ) as $row ) {
			if ( isset( $untold[ (int) $row['item_id'] ] ) ) {
				$kept[ (int) $row['author_id'] ] = true;
			} elseif ( isset( $people[ (int) $row['author_id'] ] ) ) {
				$people[ (int) $row['author_id'] ]['items'][ (int) $row['item_id'] ] = true;
			}
		}
		foreach ( self::rows( 'SELECT author_id, version_id, toc_entry_id, entry_state FROM %i', self::table( 'version_toc_authors' ) ) as $row ) {
			$id = (int) $row['author_id'];
			if ( isset( $untold[ (int) ( $versions[ (int) $row['version_id'] ] ?? 0 ) ] ) ) {
				$kept[ $id ] = true;
			} elseif ( isset( $people[ $id ] ) ) {
				$people[ $id ]['listed'] = true;
				if ( 'published' === $row['entry_state'] ) {
					$people[ $id ]['entries'][ $row['version_id'] . ' ' . $row['toc_entry_id'] ] = true;
				}
			}
		}
		foreach ( array_keys( $kept ) as $id ) {
			if ( isset( $people[ $id ] ) && ! $people[ $id ]['items'] && ! $people[ $id ]['listed'] ) {
				unset( $people[ $id ] );
			}
		}
		$this->looked['people'] = count( $people );

		$shown = static fn( array $person ): array => array(
			'id'      => (int) $person['id'],
			'name'    => $person['name'],
			'slug'    => (string) $person['slug'],
			'network' => (int) $person['network_user_id'] > 0,
			'items'   => count( $person['items'] ),
			'entries' => count( $person['entries'] ),
		);

		$alone = array(
			// The name of an account is put right in the account.
			'odd_name'      => static fn( array $person ): bool => 'custom' === $person['author_type'] && Free_Library_Person_Name::is_nobody( $person['name'] ),
			'unused_person' => static fn( array $person ): bool => 'custom' === $person['author_type'] && ! $person['items'] && ! $person['listed'],
		);
		foreach ( $alone as $check => $is_found ) {
			if ( self::wants( $wanted, $check ) ) {
				$this->people[ $check ] = array_map(
					static fn( array $person ): array => array(
						'people' => array( $shown( $person ) ),
						'detail' => (object) array(),
					),
					array_values( array_filter( $people, $is_found ) )
				);
			}
		}
		if ( ! self::wants( $wanted, 'same_person' ) ) {
			return;
		}
		foreach ( self::rows( 'SELECT author_id, alias_name FROM %i ORDER BY id', self::table( 'author_aliases' ) ) as $row ) {
			if ( isset( $people[ (int) $row['author_id'] ] ) ) {
				$people[ (int) $row['author_id'] ]['others'][] = Free_Library_Stored_Text::read( $row['alias_name'] );
			}
		}
		$identifiers = Free_Library_Author_Identifiers::of( array_keys( $people ) );
		if ( is_wp_error( $identifiers ) ) {
			throw new RuntimeException( 'The database could not be read.' );
		}
		$given = array();
		foreach ( $people as $id => $person ) {
			$given[] = array(
				'id'           => $id,
				'name'         => $person['name'],
				'others'       => $person['others'],
				'network'      => (int) $person['network_user_id'] > 0,
				'organisation' => ! in_array( (string) $person['entity_type'], array( '', 'person' ), true ),
				'confirmed'    => 'confirmed' === $person['certainty'],
				'identifiers'  => $identifiers[ $id ] ?? array(),
			);
		}
		$order  = array_flip( array_keys( $people ) );
		$groups = Free_Library_Same_Person::groups( $given );
		usort( $groups, static fn( array $one, array $other ): int => $order[ $one['ids'][0] ] <=> $order[ $other['ids'][0] ] );
		$this->people['same_person'] = array();
		foreach ( $groups as $group ) {
			$this->people['same_person'][] = array(
				'people' => array_map( static fn( int $id ): array => $shown( $people[ $id ] ), $group['ids'] ),
				'detail' => array( 'reason' => $group['reason'] ),
			);
		}
	}

	/**
	 * Item ids ordered by title, then id.
	 *
	 * @param list<int> $ids Items.
	 * @return list<int>
	 */
	private function by_title( array $ids ): array {
		$titles = array();
		foreach ( $ids as $id ) {
			$titles[ $id ] = Free_Library_Stored_Text::read( $this->items[ $id ]->title );
		}
		usort(
			$ids,
			static function ( int $one, int $other ) use ( $titles ): int {
				$order = strnatcasecmp( $titles[ $one ], $titles[ $other ] );
				return 0 !== $order ? $order : $one <=> $other;
			}
		);
		return $ids;
	}

	/**
	 * One page of rows about items.
	 *
	 * @param string                         $check    Check.
	 * @param array<int,array<string,mixed>> $found    Detail by item.
	 * @param int                            $offset   Rows before the page.
	 * @param int                            $per_page Rows in a page.
	 * @return list<array<string,mixed>>
	 */
	private function item_rows( string $check, array $found, int $offset, int $per_page ): array {
		$rows = array();
		foreach ( array_slice( $this->by_title( array_keys( $found ) ), $offset, $per_page ) as $id ) {
			$item   = $this->items[ $id ];
			$rows[] = array(
				'item'   => self::item_summary( $item, $this->types[ $id ] ?? array(), $this->items[ (int) $item->parent_id ] ?? null, self::CHECKS[ $check ][1] ),
				'detail' => $found[ $id ] ? $found[ $id ] : (object) array(),
			);
		}
		return $rows;
	}

	/**
	 * What a list for editors says about an item. Also used by the list of
	 * editions that wait.
	 *
	 * @param object                             $item   Item row.
	 * @param array{slug?:string,name?:string}   $type   Its type.
	 * @param object|null                        $parent Parent row.
	 * @param string                             $step   Editor step the link opens.
	 * @return array{id:int,title:string,type:string,type_label:string,status:string,parent:array{id:int,title:string}|null,url:string,edit_url:?string}
	 */
	public static function item_summary( object $item, array $type, ?object $parent, string $step ): array {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$base    = $page_id ? get_permalink( $page_id ) : false;
		$id      = (int) $item->id;
		return array(
			'id'         => $id,
			'title'      => Free_Library_Stored_Text::read( $item->title ),
			'type'       => $type['slug'] ?? '',
			'type_label' => $type['name'] ?? '',
			'status'     => (string) $item->status,
			'parent'     => $parent && self::shown( $parent ) ? array(
				'id'    => (int) $parent->id,
				'title' => Free_Library_Stored_Text::read( $parent->title ),
			) : null,
			'url'        => free_library_get_item_public_url( $item ),
			'edit_url'   => $base ? user_trailingslashit( trailingslashit( $base ) . 'edit-item/' . $id ) . '?step=' . $step : null,
		);
	}

	/**
	 * Whether a version is a file that readers have.
	 *
	 * @param array<string,mixed> $version Offered version.
	 */
	private static function counts( array $version ): bool {
		return 'ready' === $version['readiness_status'] && '' !== trim( (string) $version['source_value'] );
	}

	/**
	 * Where the file of a version is meant to be.
	 *
	 * @param array<string,mixed> $version Version.
	 */
	private static function where( array $version ): string {
		if ( 'google_drive' === $version['source_type'] ) {
			return 'google_drive';
		}
		if ( 'source_object' === $version['source_type'] ) {
			return 'source';
		}
		return str_starts_with( (string) $version['source_value'], 'bucket://' ) ? Free_Library_Bucket_Storage::told( 'bucket' ) : 'server';
	}

	/**
	 * Whether HTML says nothing, as the editor's `<p></p>` does.
	 *
	 * @param string $html Stored description.
	 */
	private static function is_blank_html( string $html ): bool {
		$text = html_entity_decode( wp_strip_all_tags( Free_Library_Stored_Text::read( $html ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return '' === preg_replace( '/[\s\p{Z}\x{200B}\x{FEFF}]+/u', '', $text );
	}

	/**
	 * Whether a check was asked for.
	 *
	 * @param list<string> $wanted Checks.
	 * @param string       $check  Check.
	 */
	private static function wants( array $wanted, string $check ): bool {
		return in_array( $check, $wanted, true );
	}

	/** Whether the pass has had its time. */
	private function out_of_time(): bool {
		return self::now() >= $this->until;
	}

	/** Seconds of the monotonic clock. */
	private static function now(): float {
		return hrtime( true ) / 1e9;
	}

	/** The end of the last finished look at the stored files, or null. */
	private static function files_as_of(): ?string {
		$time = Free_Library_Stored_Files_Look::state()['finished_at'] ?? null;
		return is_string( $time ) && '' !== $time ? str_replace( ' ', 'T', $time ) . 'Z' : null;
	}

	/**
	 * The name of one of the Library's tables.
	 *
	 * @param string $name Table key.
	 */
	private static function table( string $name ): string {
		return Free_Library_Stored_Files_Table::name( $name );
	}

	/**
	 * Read rows, and fail loudly: a failed read that looked empty would call the
	 * Library in order.
	 *
	 * @param string $sql Statement with placeholders.
	 * @param mixed  ...$args Values.
	 * @return list<array<string,mixed>>
	 * @throws RuntimeException When the database could not be read.
	 */
	private static function rows( string $sql, ...$args ): array {
		return Free_Library_Stored_Files_Table::rows( $sql, ...$args );
	}

	/** Say that the Library could not be read. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'doctor_unavailable', __( 'The Library could not be looked through just now. Try again in a moment; if it goes on, check the server’s error log.', 'free-library' ), array( 'status' => 503 ) );
	}
}

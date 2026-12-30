<?php
/**
 * A source world with the review store over it, shared by the folder import tests.
 *
 * The test that uses it defines proposal_store_assert() and proposal_store_same().
 *
 * @package FreeLibrary
 */

/** The world of one source, with the review store over it. */
final class Review_World {
	public Proposal_Store_World $world;
	public Free_Library_Source_Review_Store $review;
	public Free_Library_Catalogue_Work_Matcher $matcher;
	public float $seconds = 0.0;
	public float $tick    = 0.0;
	/** Accounts that may not create items. */
	public array $no_create = array();
	/** Items that may be edited. */
	public array $editable = array();
	/** What publishes a draft item, when a test publishes. */
	public ?Closure $publisher = null;

	public function __construct() {
		$this->world   = new Proposal_Store_World();
		$report        = array(
			'verified'              => true,
			'phase'                 => 'verify',
			'schema_version'        => 14,
			'target_schema_version' => 14,
			'status'                => 'verified',
			'phase_state'           => 'verified',
			'schema_state'          => 'ready',
			'marker_state'          => 'valid',
			'marker_status'         => 'ready',
			'marker_schema_version' => 14,
			'writes'                => array(
				'tables'  => array(),
				'options' => array(),
			),
			'errors'                => array(),
		);
		$this->review  = new Free_Library_Source_Review_Store(
			$this->world->db,
			'wp_',
			static fn(): array => $report,
			static fn(): string => '2026-02-03 04:05:06',
			function (): float {
				return $this->seconds += $this->tick;
			},
			// Account 5 is a reader.
			static fn( int $actor ): bool => 5 !== $actor,
			function ( int $actor ): bool {
				return ! in_array( $actor, $this->no_create, true );
			},
			function ( int $actor, int $item_id ): bool {
				return in_array( $item_id, $this->editable, true ) && ! in_array( $actor, $this->no_create, true );
			},
			function ( int $actor, int $item_id ): bool {
				return null !== $this->publisher && ( $this->publisher )( $actor, $item_id );
			}
		);
		$this->matcher = new Free_Library_Catalogue_Work_Matcher( $this->world->db, 'wp_' );
	}

	public function file( int $id, string $locator, ?string $title = null, array $with = array(), array $authors = array( 'Ann Author' ) ): void {
		if ( null !== $title ) {
			$with['metadata'] = array(
				'title'       => $title,
				'authors'     => array_map( static fn( string $name ): array => array( 'name' => $name ), $authors ),
				'description' => 'Zebra in the description only',
				'origins'     => array(
					'title'       => 'epub',
					'authors'     => 'epub',
					'description' => 'epub',
				),
			);
		}
		$this->world->file( $id, $locator, $with );
	}

	/** Group, match and save one folder as the job does. */
	public function scan_folder( string $folder, ?int $owner = null ): array {
		$loaded = $this->world->load( $folder );
		if ( 'not_found' === $loaded['reason_code'] ) {
			return array();
		}
		$works   = Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'] );
		$matches = array_merge(
			...array_map(
				fn( array $chunk ): ?array => $this->matcher->match( $chunk, $owner ),
				array_chunk( $works, Free_Library_Catalogue_Work_Matcher::MAX_WORKS )
			)
		);
		$files   = array_column( $loaded['files'], null, 'object_uuid' );
		$saved   = $this->world->save_works(
			$loaded,
			array_map( static fn( array $work, array $found ): array => Free_Library_Source_Work_Payload::build( $loaded['folder'], $files, $work, $found ), $works, $matches ),
			$folder
		);
		proposal_store_same( 'ok', $saved['state'], "folder {$folder} is saved: {$saved['reason_code']}" );
		return $saved['counts'];
	}

	/** A matching run: the stale folders are flagged and every flagged one is grouped. */
	public function scan( ?int $owner = null ): array {
		$this->world->store->flag_stale_folders( array( 'schema_version' => 1, 'scan_ref' => $this->world->scan ) );
		$waiting = $this->world->store->folders_to_group( array( 'schema_version' => 1, 'scan_ref' => $this->world->scan, 'after_id' => 0, 'limit' => 100 ) );
		$totals  = array();
		foreach ( $waiting['folders'] as $folder ) {
			$name = $this->world->column( "SELECT o.locator_ref FROM wp_free_library_source_objects o WHERE o.id = {$folder['first_object_id']}" )[0];
			foreach ( $this->scan_folder( false === strrpos( $name, '/' ) ? '' : substr( $name, 0, strrpos( $name, '/' ) ), $owner ) as $key => $count ) {
				$totals[ $key ] = ( $totals[ $key ] ?? 0 ) + $count;
			}
		}
		return $totals;
	}

	public function list( string $filter = 'all_open', string $search = '', int $page = 1, int $per_page = 100, ?string $source = null ): array {
		$result = $this->review->list_page( array( 'schema_version' => 1, 'source_id' => $source, 'filter' => $filter, 'search' => $search, 'page' => $page, 'per_page' => $per_page ) );
		proposal_store_same( 'ok', $result['state'], "the list is read: {$result['reason_code']}" );
		return $result;
	}

	/** Titles found by a search. */
	public function titles( string $search ): array {
		return array_map( static fn( array $row ): string => $row['payload']['edits']['title'] ?? $row['payload']['fields']['title'], $this->list( 'all_open', $search )['rows'] );
	}

	/** The row whose title or edited title is given. */
	public function row( string $title, string $filter = 'all_open' ): array {
		foreach ( $this->list( $filter )['rows'] as $row ) {
			if ( ( $row['payload']['edits']['title'] ?? $row['payload']['fields']['title'] ) === $title ) {
				return $row;
			}
		}
		proposal_store_assert( false, "a row titled {$title} under {$filter}" );
	}

	public static function ref( array $row ): array {
		return array( 'proposal_id' => $row['proposal_id'], 'revision' => $row['revision'] );
	}

	public function decide( string $action, array $rows, int $actor = 7, array $with = array() ): array {
		return $this->review->decide( array( 'schema_version' => 1, 'action' => $action, 'actor' => $actor, 'rows' => array_map( array( self::class, 'ref' ), $rows ) ) + $with );
	}

	public function decide_all( string $action, string $filter, string $up_to, string $search = '', array $with = array() ): array {
		return $this->review->decide( array( 'schema_version' => 1, 'action' => $action, 'actor' => 7, 'all' => array( 'source_id' => null, 'filter' => $filter, 'search' => $search, 'up_to_id' => $up_to ) ) + $with );
	}

	public function edit( array $row, array $edits ): array {
		return $this->review->edit( array( 'schema_version' => 1, 'proposal_id' => $row['proposal_id'], 'revision' => $row['revision'], 'edits' => $edits, 'actor' => 7 ) );
	}

	public function arrange( string $action, array $rows, int $actor = 7 ): array {
		return $this->world->store->arrange( array( 'schema_version' => 1, 'action' => $action, 'actor' => $actor, 'rows' => array_map( array( self::class, 'ref' ), $rows ) ), $this->matcher );
	}

	public function ignores(): int {
		return (int) $this->world->column( 'SELECT COUNT(*) FROM wp_free_library_source_ignores' )[0];
	}
}

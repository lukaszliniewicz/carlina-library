<?php
/**
 * What a person reads and decides in the review list of proposals.
 *
 * The scan's side of the same rows is Free_Library_Source_Proposal_Store.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-free-library-source-store.php';

foreach (
	array(
		'Free_Library_Source_Proposal_Store'     => 'class-free-library-source-proposal-store.php',
		'Free_Library_Bibliographic_Identifiers' => 'class-free-library-bibliographic-identifiers.php',
		'Free_Library_Source_File_Metadata'      => 'class-free-library-source-file-metadata.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * List, edit and decide proposals. No decision overwrites a row that moved on.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Review_Store {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;
	const MAX_PAGE_SIZE         = 100;
	const MAX_ROWS              = 200;
	const MAX_CHANGED           = 100;
	const MAX_WORDS             = 8;
	const MAX_SEARCH_LENGTH     = 200;
	const SEARCH_CHUNK          = 500;
	const DECIDE_SECONDS        = 10;
	const FILTERS               = array( 'to_review', 'other_format', 'in_library', 'copies', 'check', 'skipped', 'all_open', 'added', 'by_agent', 'drafts' );
	const ACTIONS               = array( 'skip', 'ignore', 'restore', 'accept', 'attach', 'take_back', 'publish' );
	/** Types a work can be given. */
	const ITEM_TYPES = array( 'book', 'article', 'audiobook' );
	/** Actions that lead to items, and so ask for the right to create them. */
	const ITEM_ACTIONS = array( 'accept', 'attach', 'take_back' );
	const EDITABLE     = array( 'title', 'authors', 'published', 'language', 'isbn', 'doi', 'item_type', 'publisher', 'series', 'series_index' );

	/**
	 * Seconds counter that limits one call of decide().
	 *
	 * @var callable
	 */
	private $seconds;

	/**
	 * Says whether an account may create items.
	 *
	 * @var callable
	 */
	private $may_create;

	/**
	 * Says whether an account may edit one item.
	 *
	 * @var callable
	 */
	private $may_edit;

	/**
	 * Publishes the draft item of one added work for an account; true when it did.
	 *
	 * @var callable
	 */
	private $publish;

	/**
	 * Configure the store.
	 *
	 * @param object        $wpdb            Database port.
	 * @param string        $table_prefix    Per-site WordPress prefix.
	 * @param mixed         $schema_verifier Read-only verifier of the source schema.
	 * @param mixed         $clock           Returns the UTC time of a write.
	 * @param callable|null $seconds         Returns a monotonic number of seconds.
	 * @param callable|null $may             Says whether an account may manage sources; the plugin's own rule by default.
	 * @param callable|null $may_create      Says whether an account may create items.
	 * @param callable|null $may_edit        Says whether an account may edit an item.
	 * @param callable|null $publish         Publishes a draft item for an account and says whether it did.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $clock = null, ?callable $seconds = null, ?callable $may = null, ?callable $may_create = null, ?callable $may_edit = null, ?callable $publish = null ) {
		$this->set_store_ports( $wpdb, $table_prefix, $schema_verifier, $clock );
		$this->may        = $may;
		$this->may_create = $may_create ?? array( self::class, 'may_create_items' );
		$this->may_edit   = $may_edit ?? array( self::class, 'may_edit_item' );
		$this->publish    = $publish ?? static function (): bool {
			return false;
		};
		$this->seconds    = $seconds ?? static function (): float {
			return hrtime( true ) / 1e9;
		};
	}

	/**
	 * Whether an account may create items: the rule of the item create route.
	 *
	 * @param int $actor Account.
	 */
	public static function may_create_items( int $actor ): bool {
		return (bool) free_library_is_editor_or_admin( $actor );
	}

	/**
	 * Whether an account may edit one item, as the item editor's own route judges it.
	 *
	 * @param int $actor   Account.
	 * @param int $item_id Item.
	 */
	public static function may_edit_item( int $actor, int $item_id ): bool {
		return free_library_user_can_edit_item( $item_id, array(), $actor ) && true === free_library_assert_item_library_writable( $item_id );
	}

	/**
	 * One page of proposals in folder order, with the number under every filter.
	 *
	 * The request has exactly these keys: schema_version, source_id (uuid, or
	 * null for every source), filter, search, page and per_page. With up_to_id
	 * besides, proposals that came after an earlier answer are left out.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed> With `total`, `rows`, `counts`, `adding`, how many
	 *         works the job is still to add or to publish, and `up_to_id`.
	 */
	public function list_page( array $request ): array {
		$request += array( 'up_to_id' => null );
		if ( ! self::exact_keys( $request, array( 'schema_version', 'source_id', 'filter', 'search', 'page', 'per_page', 'up_to_id' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_selection( $request ) || ! is_int( $request['page'] ) || $request['page'] < 1 || $request['page'] > 1000000 || ! is_int( $request['per_page'] ) || $request['per_page'] < 1 || $request['per_page'] > self::MAX_PAGE_SIZE || ( null !== $request['up_to_id'] && ! self::valid_last_id( $request['up_to_id'] ) ) ) {
			return self::failure( 'invalid_request' );
		}
		$tables = $this->ready_tables();
		if ( isset( $tables['failure'] ) ) {
			return $tables['failure'];
		}
		$source = $this->source_condition( $tables, $request['source_id'] );
		if ( isset( $source['failure'] ) ) {
			return $source['failure'];
		}
		$last  = $this->row( "SELECT COALESCE(MAX(id), 0) AS id FROM {$tables['proposals']} WHERE id > %d", array( 0 ) );
		$up_to = is_array( $last ) ? self::count_int( $last['id'] ?? null ) : null;
		if ( null === $up_to ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$up_to  = null === $request['up_to_id'] ? $up_to : min( $up_to, (int) $request['up_to_id'] );
		$source = array( $source[0] . ' AND p.id <= %d', array_merge( $source[1], array( $up_to ) ) );
		$offset = ( $request['page'] - 1 ) * $request['per_page'];
		$words  = self::words( $request['search'] );
		$found  = $words
			? $this->search_page( $tables, $source, $words, $request['filter'], $offset, $request['per_page'] )
			: $this->plain_page( $tables, $source, $request['filter'], $offset, $request['per_page'] );
		if ( null === $found ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$rows = $this->public_rows( $tables, $found['rows'] );
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		return self::success(
			array(
				'total'    => $found['counts'][ $request['filter'] ],
				'rows'     => $rows,
				'counts'   => array_diff_key( $found['counts'], array( 'adding' => true ) ),
				'adding'   => $found['counts']['adding'],
				'up_to_id' => (string) $up_to,
			)
		);
	}

	/**
	 * Whether a value is the `up_to_id` of an answer.
	 *
	 * @param mixed $id Raw value.
	 */
	private static function valid_last_id( $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/^(0|[1-9][0-9]{0,15})$/D', $id );
	}

	/**
	 * Read some proposals by their uuids, in folder order, as list_page() gives rows.
	 *
	 * The request has exactly these keys: schema_version and proposal_ids.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed> With `rows`.
	 */
	public function read( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'proposal_ids' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! is_array( $request['proposal_ids'] ) || array() === $request['proposal_ids'] || count( $request['proposal_ids'] ) > self::MAX_ROWS || array_filter( $request['proposal_ids'], array( self::class, 'valid_uuid' ) ) !== $request['proposal_ids'] ) {
			return self::failure( 'invalid_request' );
		}
		$tables = $this->ready_tables();
		if ( isset( $tables['failure'] ) ) {
			return $tables['failure'];
		}
		$ids   = array_values( $request['proposal_ids'] );
		$found = $this->rows(
			self::select_rows( $tables ) . ' WHERE p.proposal_uuid IN ( ' . self::placeholders( $ids ) . ' ) ORDER BY p.id ASC',
			$ids
		);
		$rows  = null === $found ? null : $this->public_rows( $tables, $found );
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		return $rows ? self::success( array( 'rows' => $rows ) ) : self::failure( 'not_found' );
	}

	/**
	 * Keep a person's corrections beside what the files say.
	 *
	 * The request has exactly these keys: schema_version, proposal_id, revision,
	 * edits and actor. A null takes an edit back, and an empty text or list
	 * says that there is none, which is kept like any edit; only the title may
	 * not be empty. Only an open or skipped proposal is written.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed> With `revision`.
	 */
	public function edit( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'proposal_id', 'revision', 'edits', 'actor' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_uuid( $request['proposal_id'] ) || ! self::valid_positive_input( $request['revision'] ) || ! self::valid_positive_input( $request['actor'] ) ) {
			return self::failure( 'invalid_request' );
		}
		if ( ! $this->may( (int) $request['actor'] ) ) {
			return self::failure( 'forbidden' );
		}
		$changes = self::clean_edits( $request['edits'] );
		if ( is_string( $changes ) ) {
			return self::failure( $changes );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$tables = $this->ready_tables();
		if ( isset( $tables['failure'] ) ) {
			return $tables['failure'];
		}
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$row = $this->row( "SELECT id, proposal_state, revision, payload, payload_fingerprint FROM {$tables['proposals']} WHERE proposal_uuid = %s LIMIT 1 FOR UPDATE", array( $request['proposal_id'] ) );
			if ( null === $row ) {
				return $this->abort( 'not_found' );
			}
			$payload  = is_array( $row ) ? json_decode( (string) $row['payload'], true ) : null;
			$revision = is_array( $row ) ? self::positive_int( $row['revision'] ) : null;
			if ( ! is_array( $row ) || ! is_array( $payload ) || null === $revision ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( (int) $request['revision'] !== $revision || ! in_array( $row['proposal_state'], array( 'open', 'deferred' ), true ) ) {
				return $this->abort( 'state_conflict', 'conflict' );
			}
			$edits = array_filter(
				array_merge( $payload['edits'] ?? array(), $changes ),
				static function ( $value ): bool {
					return null !== $value;
				}
			);
			// A correction never costs what the files say: that is what taking it back returns to.
			$encoded = Free_Library_Source_Work_Payload::encode( $payload, $edits, true );
			if ( 'accepted' !== $encoded['state'] ) {
				return $this->abort( 'payload_too_large' );
			}
			if ( $encoded['fingerprint'] !== $row['payload_fingerprint'] ) {
				++$revision;
				if ( 1 !== $this->write(
					"UPDATE {$tables['proposals']} SET revision = %d, payload = %s, payload_fingerprint = %s, updated_at = %s WHERE id = %d",
					array( $revision, $encoded['payload'], $encoded['fingerprint'], $timestamp, (int) $row['id'] )
				) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
			}
			if ( ! $this->commit() ) {
				return self::failure( $this->rollback_unconfirmed ? 'rollback_unconfirmed' : 'transient_failure', 'unavailable' );
			}
			return self::success( array( 'revision' => $revision ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Skip, ignore or restore proposals, accept them and take them back, or
	 * publish the drafts of added ones. Restoring opens a skipped or ignored
	 * one. `accept` and `attach` leave the rest to the apply job, as `take_back`
	 * does. `publish` saves each item at once, see publish().
	 *
	 * The request has exactly the keys schema_version, action, actor and one of
	 * `rows` (at most MAX_ROWS, each with proposal_id and revision) or `all`
	 * (source_id, filter, search and up_to_id); `attach` takes rows only, and
	 * `item_id`. With `all`, `accept` leaves out what the catalogue already has.
	 * `accept` may say `publish`, and then each draft is published once it is made.
	 * Every chunk is a transaction of
	 * its own. After DECIDE_SECONDS the answer says `more`, and the same request
	 * goes on where this one stopped, as what was decided is no longer eligible.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed> With `done`, `changed`, `changed_count`, `more`,
	 *         `waiting`, how many are published as soon as their drafts are made,
	 *         and `sources`, the uuids of the sources whose apply job has work.
	 */
	public function decide( array $request ): array {
		$all    = array_key_exists( 'all', $request );
		$wished = $request['publish'] ?? false;
		if ( array_key_exists( 'publish', $request ) ) {
			if ( ! is_bool( $wished ) || 'accept' !== ( $request['action'] ?? null ) ) {
				return self::failure( 'invalid_request' );
			}
			unset( $request['publish'] );
		}
		$attach = 'attach' === ( $request['action'] ?? null );
		$keys   = array( 'schema_version', 'action', 'actor', $all ? 'all' : 'rows' );
		if ( ! self::exact_keys( $request, $attach ? array_merge( $keys, array( 'item_id' ) ) : $keys ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! in_array( $request['action'], self::ACTIONS, true ) || ! self::valid_positive_input( $request['actor'] ) || ( $attach && ( $all || ! self::valid_positive_input( $request['item_id'] ) ) ) ) {
			return self::failure( 'invalid_request' );
		}
		if ( ! $this->may( (int) $request['actor'] ) ) {
			return self::failure( 'forbidden' );
		}
		if ( in_array( $request['action'], self::ITEM_ACTIONS, true ) && ! call_user_func( $this->may_create, (int) $request['actor'] ) ) {
			return self::failure( 'cannot_create' );
		}
		$item_id = $attach ? (int) $request['item_id'] : 0;
		if ( $attach && ! call_user_func( $this->may_edit, (int) $request['actor'], $item_id ) ) {
			return self::failure( 'cannot_edit' );
		}
		$revisions = $all ? array() : self::row_revisions( $request['rows'] );
		$selection = $all ? $request['all'] : null;
		if ( null === $revisions || ( $all && ( ! is_array( $selection ) || ! self::exact_keys( $selection, array( 'source_id', 'filter', 'search', 'up_to_id' ) ) || ! self::valid_selection( $selection ) || ! self::valid_last_id( $selection['up_to_id'] ) ) ) ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$tables = $this->ready_tables();
		if ( isset( $tables['failure'] ) ) {
			return $tables['failure'];
		}
		$action = $request['action'];
		$actor  = (int) $request['actor'];
		if ( 'publish' === $action ) {
			return $this->publish( $tables, $all ? $selection : null, $revisions, $actor );
		}
		$done    = 0;
		$changed = array();
		$more    = false;
		$sources = array();
		if ( ! $all ) {
			$result = $this->decide_chunk( $tables, $action, $revisions, $actor, $timestamp, $item_id, $wished );
			if ( isset( $result['failure'] ) ) {
				return $result['failure'];
			}
			$done    = $result['done'];
			$changed = $result['changed'];
			$sources = $result['sources'];
		} else {
			$selected = $this->selected( $tables, $action, $selection );
			if ( isset( $selected['failure'] ) ) {
				return $selected['failure'];
			}
			list( 'where' => $where, 'args' => $args, 'words' => $words ) = $selected;
			$deadline = call_user_func( $this->seconds ) + self::DECIDE_SECONDS;
			$after    = 0;
			do {
				$rows      = $this->rows(
					"SELECT p.id, p.proposal_uuid, p.revision, p.payload FROM {$tables['proposals']} p WHERE {$where} AND p.id > %d ORDER BY p.id ASC LIMIT %d",
					array_merge( $args, array( $after, self::MAX_ROWS ) )
				);
				$result    = null === $rows
					? array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) )
					: array(
						'done'    => 0,
						'changed' => array(),
						'sources' => array(),
					);
				$revisions = array();
				foreach ( $rows ?? array() as $row ) {
					$after = (int) $row['id'];
					if ( self::has_words( (string) $row['payload'], $words ) ) {
						$revisions[ (string) $row['proposal_uuid'] ] = (int) $row['revision'];
					}
				}
				if ( $revisions ) {
					$result = $this->decide_chunk( $tables, $action, $revisions, $actor, $timestamp, 0, $wished );
				}
				if ( isset( $result['failure'] ) ) {
					if ( 0 === $done ) {
						return $result['failure'];
					}
					// What earlier chunks did is kept and told. The next request meets the failure, if it lasts.
					$more = true;
					break;
				}
				$done   += $result['done'];
				$changed = array_merge( $changed, $result['changed'] );
				$sources = array_merge( $sources, $result['sources'] );
				$more    = self::MAX_ROWS === count( $rows ?? array() );
			} while ( $more && call_user_func( $this->seconds ) < $deadline );
		}
		return self::decided( $done, $changed, $more, $sources );
	}

	/**
	 * Publish the drafts of added works, each as a save of its own.
	 *
	 * Drafts are made one after another in the background. A work whose draft is
	 * still to come is marked first, and the job publishes it once it is made; what
	 * the job has finished by then is published here. So none falls between the two.
	 *
	 * Nothing is written to the proposals: a published item makes its row no
	 * longer eligible, so the same request goes on with the drafts that are left.
	 * After DECIDE_SECONDS it answers `more`, but only once it has published
	 * something, so that works which cannot be published never hold up the
	 * rest. Each such request tries them again, so those of `all` are told only
	 * by the answer that reaches the end of the list.
	 *
	 * @param array<string,string>     $tables    Table names.
	 * @param array<array-key,mixed>|null $selection The `all` of the request, or null for named rows.
	 * @param array<string,int>        $revisions Revision the person saw of each named row, by proposal uuid.
	 * @param int                      $actor     Who publishes.
	 * @return array<string,mixed> As decide() answers.
	 */
	private function publish( array $tables, ?array $selection, array $revisions, int $actor ): array {
		$item   = "(SELECT w.item_id FROM {$tables['reservations']} w WHERE w.proposal_id = p.id) AS item_id";
		$done   = 0;
		$failed = array();
		$more   = false;
		if ( null === $selection ) {
			$uuids  = array_map( 'strval', array_keys( $revisions ) );
			$list   = 'p.proposal_uuid IN ( ' . self::placeholders( $uuids ) . ' )';
			$coming = $this->rows( "SELECT p.id, p.proposal_uuid, p.revision, p.source_id FROM {$tables['proposals']} p WHERE {$list} AND " . self::eligible( $tables, 'await' ) . ' ORDER BY p.id ASC', $uuids );
			$marked = null === $coming ? null : $this->await_drafts( $tables, self::as_seen( $coming, $revisions ), $actor );
			if ( null === $marked ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$revisions = array_diff_key( $revisions, array_flip( $marked['uuids'] ) );
			$rows      = $this->rows( "SELECT p.id, p.proposal_uuid, p.revision, {$item} FROM {$tables['proposals']} p WHERE {$list} AND " . self::eligible( $tables, 'publish' ) . ' ORDER BY p.id ASC', $uuids );
			if ( null === $rows ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			foreach ( self::as_seen( $rows, $revisions ) as $row ) {
				if ( $this->published( $tables, $actor, $row ) ) {
					++$done;
					unset( $revisions[ $row['proposal_uuid'] ] );
				}
			}
			return self::decided( $done, array_map( 'strval', array_keys( $revisions ) ), false, $marked['sources'], count( $marked['uuids'] ) );
		}
		$marked = $this->await_all( $tables, $selection, $actor );
		if ( isset( $marked['failure'] ) ) {
			return $marked['failure'];
		}
		$selected = $this->selected( $tables, 'publish', $selection );
		if ( isset( $selected['failure'] ) ) {
			return $selected['failure'];
		}
		$deadline = call_user_func( $this->seconds ) + self::DECIDE_SECONDS;
		$after    = 0;
		do {
			$rows = $this->rows(
				"SELECT p.id, p.proposal_uuid, p.payload, {$item} FROM {$tables['proposals']} p WHERE {$selected['where']} AND p.id > %d ORDER BY p.id ASC LIMIT %d",
				array_merge( $selected['args'], array( $after, self::MAX_ROWS ) )
			);
			if ( null === $rows ) {
				if ( 0 === $done && ! $marked['uuids'] ) {
					return self::failure( 'transient_failure', 'unavailable' );
				}
				$more = true;
				break;
			}
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				if ( ! self::has_words( (string) $row['payload'], $selected['words'] ) ) {
					continue;
				}
				if ( $done > 0 && call_user_func( $this->seconds ) >= $deadline ) {
					$more = true;
					break 2;
				}
				if ( $this->published( $tables, $actor, $row ) ) {
					++$done;
				} elseif ( ! isset( $marked['uuids'][ $row['proposal_uuid'] ] ) ) {
					// A draft whose cover is still to come is told among those that wait.
					$failed[] = (string) $row['proposal_uuid'];
				}
			}
		} while ( self::MAX_ROWS === count( $rows ) );
		return self::decided( $done, $more ? array() : $failed, $more, $marked['sources'], count( $marked['uuids'] ) );
	}

	/**
	 * Those rows that are still as the person saw them.
	 *
	 * @param array<int,RawRecord> $rows      Rows with `proposal_uuid` and `revision`.
	 * @param array<string,int>    $revisions Revision the person saw, by proposal uuid.
	 * @return list<RawRecord>
	 */
	private static function as_seen( array $rows, array $revisions ): array {
		return array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $revisions ): bool {
					return (int) $row['revision'] === ( $revisions[ $row['proposal_uuid'] ] ?? null );
				}
			)
		);
	}

	/**
	 * Mark every work of a list whose draft is still to come, to be published once it is made.
	 *
	 * @param array<string,string>   $tables    Table names.
	 * @param array<array-key,mixed> $selection Admitted `all` of a request.
	 * @param int                    $actor     Who publishes.
	 * @return array{uuids:array<string,true>,sources:list<string>}|array{failure:array<string,mixed>}
	 */
	private function await_all( array $tables, array $selection, int $actor ): array {
		$selected = $this->selected( $tables, 'await', $selection );
		if ( isset( $selected['failure'] ) ) {
			return array( 'failure' => $selected['failure'] );
		}
		$after   = 0;
		$uuids   = array();
		$sources = array();
		do {
			$rows   = $this->rows(
				"SELECT p.id, p.proposal_uuid, p.source_id, p.payload FROM {$tables['proposals']} p WHERE {$selected['where']} AND p.id > %d ORDER BY p.id ASC LIMIT %d",
				array_merge( $selected['args'], array( $after, self::MAX_ROWS ) )
			);
			$coming = array();
			foreach ( $rows ?? array() as $row ) {
				$after = (int) $row['id'];
				if ( self::has_words( (string) $row['payload'], $selected['words'] ) ) {
					$coming[] = $row;
				}
			}
			$marked = null === $rows ? null : $this->await_drafts( $tables, $coming, $actor );
			if ( null === $marked ) {
				return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
			}
			$uuids  += array_fill_keys( $marked['uuids'], true );
			$sources = array_merge( $sources, $marked['sources'] );
		} while ( self::MAX_ROWS === count( $rows ) );
		return array(
			'uuids'   => $uuids,
			'sources' => $sources,
		);
	}

	/**
	 * Have the job publish some works once their drafts are made, in one transaction.
	 *
	 * The job locks the same rows, so each work is either marked before its draft
	 * is made or has it by now, and is then left out.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param array<int,RawRecord> $rows   Proposals with `id`, `proposal_uuid` and `source_id`.
	 * @param int                  $actor  Who publishes.
	 * @return array{uuids:list<string>,sources:list<string>}|null
	 */
	private function await_drafts( array $tables, array $rows, int $actor ): ?array {
		$marked = array(
			'uuids'   => array(),
			'sources' => array(),
		);
		if ( ! $rows ) {
			return $marked;
		}
		if ( ! $this->begin_transaction() ) {
			return null;
		}
		$done = false;
		try {
			$rows = array_column( $rows, null, 'id' );
			$held = $this->rows( "SELECT id, proposal_id, reservation_state, progress FROM {$tables['reservations']} WHERE proposal_id IN ( " . implode( ', ', array_fill( 0, count( $rows ), '%d' ) ) . ' ) ORDER BY id ASC FOR UPDATE', array_keys( $rows ) );
			if ( null === $held ) {
				return null;
			}
			$written = array();
			$sources = array();
			foreach ( $held as $reservation ) {
				$progress = json_decode( (string) $reservation['progress'], true );
				if ( ! is_array( $progress ) || isset( $progress['target_item_id'] ) || ( 'reserved' !== $reservation['reservation_state'] && ( 'applied' !== $reservation['reservation_state'] || ( 'pending' !== ( $progress['cover'] ?? null ) && ! isset( $progress['publish'] ) ) ) ) ) {
					continue;
				}
				$row               = $rows[ (int) $reservation['proposal_id'] ];
				$marked['uuids'][] = (string) $row['proposal_uuid'];
				$sources[]         = $row['source_id'];
				if ( $actor !== ( $progress['publish'] ?? null ) ) {
					$written[ (string) json_encode( (object) array_merge( $progress, array( 'publish' => $actor ) ) ) ][] = (int) $reservation['id'];
				}
			}
			$timestamp = $this->now();
			foreach ( $written as $progress => $ids ) {
				// Most have the same progress, so this is one statement rather than hundreds.
				if ( null === $timestamp || count( $ids ) !== $this->write(
					"UPDATE {$tables['reservations']} SET progress = %s, revision = revision + 1, updated_at = %s WHERE id IN ( " . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )',
					array_merge( array( (string) $progress, $timestamp ), $ids )
				) ) {
					return null;
				}
			}
			$names = $sources ? $this->source_uuids( $tables, $sources ) : array();
			if ( null === $names ) {
				return null;
			}
			$marked['sources'] = $names;
			$done              = $this->commit();
			return $done ? $marked : null;
		} catch ( Throwable $exception ) {
			return null;
		} finally {
			if ( ! $done ) {
				$this->rollback();
			}
		}
	}

	/**
	 * Publish one item. Whatever goes wrong with it stays with it.
	 *
	 * Somebody may have taken the work back since its row was read. A cover still
	 * to come would be lost to the save, so its draft waits for it, and one that
	 * the job is about to publish is left to it.
	 *
	 * @param array<string,string>  $tables Table names.
	 * @param int                   $actor  Who publishes.
	 * @param array<string,?string> $row    Proposal with `id` and `item_id`.
	 */
	private function published( array $tables, int $actor, array $row ): bool {
		$still = $this->rows(
			"SELECT p.id FROM {$tables['proposals']} p INNER JOIN {$tables['reservations']} c ON c.proposal_id = p.id WHERE p.id = %d AND INSTR( c.progress, '\"cover\":\"pending\"' ) = 0 AND INSTR( c.progress, '\"publish\":' ) = 0 AND " . self::eligible( $tables, 'publish' ),
			array( (int) $row['id'] )
		);
		if ( array() === (array) $still ) {
			return false;
		}
		try {
			return true === call_user_func( $this->publish, $actor, (int) $row['item_id'] );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * The condition on p that finds what a request for all of a list means.
	 *
	 * The words of a search are only roughly found by it: has_words() decides.
	 *
	 * @param array<string,string>   $tables    Table names.
	 * @param string                 $action    One of ACTIONS, or await.
	 * @param array<array-key,mixed> $selection Admitted `all` of a request.
	 * @return array{where:string,args:list<int|string>,words:list<string>}|array{failure:array<string,mixed>}
	 */
	private function selected( array $tables, string $action, array $selection ): array {
		$source = $this->source_condition( $tables, $selection['source_id'] );
		if ( isset( $source['failure'] ) ) {
			return $source;
		}
		$filters  = $this->filters( $tables );
		$eligible = self::eligible( $tables, $action );
		// An item that exists is only doubled by naming the row.
		$eligible               .= 'accept' === $action ? " AND p.proposal_kind <> 'known_work'" : '';
		$words                   = self::words( $selection['search'] );
		list( $like, $patterns ) = self::like( $words );
		return array(
			'where' => "{$source[0]} AND p.id <= %d AND {$filters[ $selection['filter'] ]} AND {$eligible}{$like}",
			'args'  => array_merge( $source[1], array( (int) $selection['up_to_id'] ), $patterns ),
			'words' => $words,
		);
	}

	/**
	 * The answer of decide().
	 *
	 * @param int          $done    How many were decided.
	 * @param list<string> $changed Uuids of those that were not.
	 * @param bool         $more    Whether the same request has more to do.
	 * @param list<string> $sources Uuids of the sources whose apply job has work.
	 * @param int          $waiting How many are published as soon as their drafts are made.
	 * @return array<string,mixed>
	 */
	private static function decided( int $done, array $changed, bool $more, array $sources, int $waiting = 0 ): array {
		return self::success(
			array(
				'done'          => $done,
				'changed'       => array_map(
					static function ( string $uuid ): array {
						return array( 'proposal_id' => $uuid );
					},
					array_slice( $changed, 0, self::MAX_CHANGED )
				),
				'changed_count' => count( $changed ),
				'more'          => $more,
				'waiting'       => $waiting,
				'sources'       => array_values( array_unique( $sources ) ),
			)
		);
	}

	/**
	 * Decide some rows in one transaction.
	 *
	 * @param array<string,string> $tables    Table names.
	 * @param string               $action    One of ACTIONS.
	 * @param array<string,int>    $revisions Revision the person saw, by proposal uuid.
	 * @param int                  $actor     Who decides.
	 * @param string               $timestamp Write time.
	 * @param int                  $item_id   Item to attach to, or zero.
	 * @param bool                 $wished    Whether the drafts are to be published once they are made.
	 * @return array{done:int,changed:list<string>,sources:list<string>}|array{failure:array<string,mixed>}
	 */
	private function decide_chunk( array $tables, string $action, array $revisions, int $actor, string $timestamp, int $item_id, bool $wished ): array {
		$unavailable = 'transient_failure';
		if ( ! $this->begin_transaction() ) {
			return array( 'failure' => self::failure( $unavailable, 'unavailable' ) );
		}
		try {
			$eligible = self::eligible( $tables, $action );
			$uuids    = array_map( 'strval', array_keys( $revisions ) );
			$rows     = $this->rows(
				"SELECT p.id, p.proposal_uuid, p.source_id, p.revision, p.payload, CASE WHEN {$eligible} THEN 1 ELSE 0 END AS eligible FROM {$tables['proposals']} p WHERE p.proposal_uuid IN ( " . self::placeholders( $uuids ) . ' ) ORDER BY p.id ASC FOR UPDATE',
				$uuids
			);
			if ( null === $rows ) {
				return array( 'failure' => $this->abort( $unavailable, 'unavailable' ) );
			}
			$taken = array();
			foreach ( $rows as $row ) {
				if ( '1' === (string) $row['eligible'] && (int) $row['revision'] === $revisions[ $row['proposal_uuid'] ] ) {
					$taken[ (int) $row['id'] ] = $row;
					unset( $revisions[ $row['proposal_uuid'] ] );
				}
			}
			$sources = array();
			$written = true;
			if ( $taken && in_array( $action, self::ITEM_ACTIONS, true ) ) {
				$written = $this->reserve( $tables, $action, $taken, $actor, $timestamp, $item_id, $wished );
				$sources = $written ? $this->source_uuids( $tables, array_column( $taken, 'source_id' ) ) : array();
				$written = $written && null !== $sources;
			} elseif ( $taken ) {
				$written = $this->apply( $tables, $action, $taken, $actor, $timestamp );
			}
			if ( ! $written ) {
				return array( 'failure' => $this->abort( $unavailable, 'unavailable' ) );
			}
			if ( ! $this->commit() ) {
				return array( 'failure' => self::failure( $this->rollback_unconfirmed ? 'rollback_unconfirmed' : $unavailable, 'unavailable' ) );
			}
			return array(
				'done'    => count( $taken ),
				'changed' => array_map( 'strval', array_keys( $revisions ) ),
				'sources' => (array) $sources,
			);
		} catch ( Throwable $exception ) {
			return array( 'failure' => $this->abort( $unavailable, 'unavailable' ) );
		}
	}

	/**
	 * Write one decision on locked, eligible proposals.
	 *
	 * @param array<string,string> $tables    Table names.
	 * @param string               $action    One of ACTIONS.
	 * @param array<int,RawRecord> $rows      Rows by proposal id.
	 * @param int                  $actor     Who decides.
	 * @param string               $timestamp Write time.
	 * @return bool False when a write failed.
	 */
	private function apply( array $tables, string $action, array $rows, int $actor, string $timestamp ): bool {
		$ids     = array_keys( $rows );
		$list    = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$state   = 'restore' === $action ? 'open' : 'deferred';
		$decided = 'proposal_state = %s, revision = revision + 1, decided_by = %d, decided_at = %s, updated_at = %s';
		$values  = array( $state, $actor, $timestamp, $timestamp );
		if ( 'skip' === $action ) {
			return count( $ids ) === $this->write( "UPDATE {$tables['proposals']} SET {$decided} WHERE id IN ( {$list} )", array_merge( $values, $ids ) );
		}
		$ignored = array();
		foreach ( $rows as $id => $row ) {
			$payload = json_decode( (string) $row['payload'], true );
			if ( ! is_array( $payload ) ) {
				return false;
			}
			// A skipped proposal that was never ignored keeps its payload.
			if ( 'restore' === $action && true !== ( $payload['ignored'] ?? null ) ) {
				if ( 1 !== $this->write( "UPDATE {$tables['proposals']} SET {$decided} WHERE id = %d", array_merge( $values, array( $id ) ) ) ) {
					return false;
				}
				continue;
			}
			$ignored[] = $id;
			if ( 'ignore' === $action ) {
				$payload['ignored'] = true;
			} else {
				unset( $payload['ignored'] );
			}
			$encoded = Free_Library_Source_Work_Payload::encode( $payload, $payload['edits'] ?? array() );
			if ( 'accepted' !== $encoded['state'] || 1 !== $this->write(
				"UPDATE {$tables['proposals']} SET {$decided}, payload = %s, payload_fingerprint = %s WHERE id = %d",
				array_merge( $values, array( $encoded['payload'], $encoded['fingerprint'], $id ) )
			) ) {
				return false;
			}
		}
		if ( ! $ignored ) {
			return true;
		}
		$list  = implode( ', ', array_fill( 0, count( $ignored ), '%d' ) );
		$files = "FROM {$tables['members']} m INNER JOIN {$tables['objects']} o ON o.id = m.source_object_id";
		$mine  = "m.proposal_id IN ( {$list} ) AND m.object_role = 'file'";
		if ( 'ignore' === $action ) {
			return null !== $this->write(
				"INSERT INTO {$tables['ignores']} (source_id, locator_fingerprint, actor_id, created_at) SELECT o.source_id, o.locator_fingerprint, %d, %s {$files} LEFT JOIN {$tables['ignores']} i ON i.source_id = o.source_id AND i.locator_fingerprint = o.locator_fingerprint WHERE {$mine} AND i.id IS NULL",
				array_merge( array( $actor, $timestamp ), $ignored )
			);
		}
		// The folders are grouped again by the next matching run, as their files may have changed meanwhile.
		return null !== $this->write(
			"DELETE FROM {$tables['ignores']} WHERE EXISTS (SELECT 1 {$files} WHERE {$mine} AND o.source_id = {$tables['ignores']}.source_id AND o.locator_fingerprint = {$tables['ignores']}.locator_fingerprint)",
			$ignored
		) && null !== $this->write(
			"UPDATE {$tables['analyses']} SET needs_grouping = 1 WHERE source_object_id IN (SELECT m.source_object_id FROM {$tables['members']} m WHERE {$mine})",
			$ignored
		);
	}

	/**
	 * Accept, attach or take back locked, eligible proposals: the reservation
	 * of each says what the apply job is to do. A proposal accepted again
	 * reuses its row.
	 *
	 * @param array<string,string> $tables    Table names.
	 * @param string               $action    One of ITEM_ACTIONS.
	 * @param array<int,RawRecord> $rows      Rows by proposal id.
	 * @param int                  $actor     Who decides.
	 * @param string               $timestamp Write time.
	 * @param int                  $item_id   Item to attach to, or zero.
	 * @param bool                 $wished    Whether the drafts are to be published once they are made.
	 * @return bool False when a write failed.
	 */
	private function reserve( array $tables, string $action, array $rows, int $actor, string $timestamp, int $item_id, bool $wished ): bool {
		$ids  = array_keys( $rows );
		$held = $this->rows( "SELECT id, proposal_id, progress FROM {$tables['reservations']} WHERE proposal_id IN ( " . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' ) ORDER BY id ASC FOR UPDATE', $ids );
		if ( null === $held ) {
			return false;
		}
		$held = array_column( $held, null, 'proposal_id' );
		foreach ( $rows as $id => $row ) {
			$revision = (int) $row['revision'] + 1;
			// A withdrawal keeps the proposal applied until the job is through.
			$state = 'take_back' === $action ? 'applied' : 'accepted';
			if ( 1 !== $this->write(
				"UPDATE {$tables['proposals']} SET proposal_state = %s, revision = %d, decided_by = %d, decided_at = %s, updated_at = %s WHERE id = %d",
				array( $state, $revision, $actor, $timestamp, $timestamp, $id )
			) ) {
				return false;
			}
			if ( 'take_back' === $action ) {
				$progress = json_decode( (string) ( $held[ $id ]['progress'] ?? '' ), true );
				if ( ! is_array( $progress ) ) {
					return false;
				}
				unset( $progress['reason'], $progress['attempts'], $progress['publish'] );
				$written = $this->write(
					"UPDATE {$tables['reservations']} SET reservation_state = 'withdrawing', actor_id = %d, progress = %s, revision = revision + 1, updated_at = %s WHERE id = %d",
					array( $actor, (string) json_encode( (object) $progress ), $timestamp, (int) $held[ $id ]['id'] )
				);
			} else {
				$progress = (string) json_encode( (object) ( ( $item_id ? array( 'target_item_id' => $item_id ) : array() ) + ( $wished ? array( 'publish' => $actor ) : array() ) ) );
				$key      = hash( 'sha256', $row['proposal_uuid'] . "\n" . $revision );
				$written  = isset( $held[ $id ] )
					? $this->write(
						"UPDATE {$tables['reservations']} SET proposal_revision = %d, creation_key = %s, reservation_state = 'reserved', item_id = NULL, progress = %s, actor_id = %d, revision = revision + 1, updated_at = %s WHERE id = %d",
						array( $revision, $key, $progress, $actor, $timestamp, (int) $held[ $id ]['id'] )
					)
					: $this->write(
						"INSERT INTO {$tables['reservations']} (proposal_id, proposal_revision, creation_key, reservation_state, item_id, progress, actor_id, revision, created_at, updated_at) VALUES (%d, %d, %s, 'reserved', NULL, %s, %d, 1, %s, %s)",
						array( $id, $revision, $key, $progress, $actor, $timestamp, $timestamp )
					);
			}
			if ( 1 !== $written ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The uuids of some sources.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param array<int,mixed>     $ids    Source ids.
	 * @return list<string>|null
	 */
	private function source_uuids( array $tables, array $ids ): ?array {
		$ids  = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$rows = $this->rows( "SELECT source_uuid FROM {$tables['sources']} WHERE id IN ( " . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', $ids );
		return null === $rows ? null : array_map( 'strval', array_column( $rows, 'source_uuid' ) );
	}

	/**
	 * A page and its counts, straight from the database.
	 *
	 * @param array<string,string>             $tables   Table names.
	 * @param array{0:string,1:array<int,int>} $source   Condition on p and its values.
	 * @param string                           $filter   Filter of the page.
	 * @param int                              $offset   Rows before the page.
	 * @param int                              $per_page Rows of the page.
	 * @return array{counts:array<string,int>,rows:array<int,RawRecord>}|null
	 */
	private function plain_page( array $tables, array $source, string $filter, int $offset, int $per_page ): ?array {
		$filters = $this->filters( $tables );
		$sums    = array();
		foreach ( $filters as $name => $condition ) {
			$sums[] = "COALESCE(SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END), 0) AS f_{$name}";
		}
		$counted = $this->row( 'SELECT ' . implode( ', ', $sums ) . " FROM {$tables['proposals']} p WHERE {$source[0]}", $source[1] );
		$rows    = $this->rows(
			self::select_rows( $tables ) . " WHERE {$source[0]} AND {$filters[ $filter ]} ORDER BY p.id ASC LIMIT %d OFFSET %d",
			array_merge( $source[1], array( $per_page, $offset ) )
		);
		if ( ! is_array( $counted ) || null === $rows ) {
			return null;
		}
		$counts = array();
		foreach ( array_keys( $filters ) as $name ) {
			$counts[ $name ] = (int) $counted[ 'f_' . $name ];
		}
		return array(
			'counts' => $counts,
			'rows'   => $rows,
		);
	}

	/**
	 * A page and its counts of a search: every candidate is read.
	 *
	 * The database's LIKE finds the words anywhere in the payload, under its own
	 * collation; has_words() then drops those found only outside the title, the
	 * authors, the file names and the folder.
	 *
	 * @param array<string,string>             $tables   Table names.
	 * @param array{0:string,1:array<int,int>} $source   Condition on p and its values.
	 * @param string[]                         $words    Words searched for.
	 * @param string                           $filter   Filter of the page.
	 * @param int                              $offset   Rows before the page.
	 * @param int                              $per_page Rows of the page.
	 * @return array{counts:array<string,int>,rows:array<int,RawRecord>}|null
	 */
	private function search_page( array $tables, array $source, array $words, string $filter, int $offset, int $per_page ): ?array {
		$flags   = '';
		$filters = $this->filters( $tables );
		foreach ( $filters as $name => $condition ) {
			$flags .= ", CASE WHEN {$condition} THEN 1 ELSE 0 END AS f_{$name}";
		}
		list( $like, $patterns ) = self::like( $words );
		$counts                  = array_fill_keys( array_keys( $filters ), 0 );
		$page                    = array();
		$after                   = 0;
		do {
			$rows = $this->rows(
				self::select_rows( $tables, $flags ) . " WHERE {$source[0]} AND p.proposal_state IN ( 'open', 'deferred', 'accepted', 'applied' ){$like} AND p.id > %d ORDER BY p.id ASC LIMIT %d",
				array_merge( $source[1], $patterns, array( $after, self::SEARCH_CHUNK ) )
			);
			if ( null === $rows ) {
				return null;
			}
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				if ( ! self::has_words( (string) $row['payload'], $words ) ) {
					continue;
				}
				if ( '1' === (string) $row[ 'f_' . $filter ] && $counts[ $filter ] >= $offset && count( $page ) < $per_page ) {
					$page[] = $row;
				}
				foreach ( array_keys( $filters ) as $name ) {
					$counts[ $name ] += (int) $row[ 'f_' . $name ];
				}
			}
		} while ( self::SEARCH_CHUNK === count( $rows ) );
		return array(
			'counts' => $counts,
			'rows'   => $page,
		);
	}

	/**
	 * Admit rows for the caller, naming the original of each copy that no item holds.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param array<int,RawRecord> $found  Database rows.
	 * @return list<array<string,mixed>>|null
	 */
	private function public_rows( array $tables, array $found ): ?array {
		$rows      = array();
		$originals = array();
		foreach ( $found as $row ) {
			$payload = json_decode( (string) $row['payload'], true );
			if ( ! is_array( $payload ) ) {
				return null;
			}
			if ( isset( $payload['duplicate_of']['object_uuid'] ) && null === ( $payload['duplicate_of']['item_id'] ?? null ) ) {
				$originals[ (string) $payload['duplicate_of']['object_uuid'] ] = null;
			}
			$progress = json_decode( (string) ( $row['reservation_progress'] ?? '' ), true );
			if ( 'returned' === ( $row['reservation_state'] ?? null ) && (int) $row['reserved_revision'] !== (int) $row['revision'] ) {
				// Why it was not added is said until the work changes.
				$progress = array();
			}
			$rows[] = array(
				'proposal_id' => (string) $row['proposal_uuid'],
				'revision'    => (int) $row['revision'],
				'state'       => (string) $row['proposal_state'],
				'kind'        => (string) $row['proposal_kind'],
				'source_id'   => (string) $row['source_uuid'],
				'payload'     => $payload,
				'reservation' => null === ( $row['reservation_state'] ?? null ) ? null : array(
					'state'    => (string) $row['reservation_state'],
					'item_id'  => (int) $row['reservation_item_id'],
					'progress' => is_array( $progress ) ? $progress : array(),
				),
			);
		}
		if ( $originals ) {
			$uuids   = array_map( 'strval', array_keys( $originals ) );
			$objects = $this->rows( "SELECT o.object_uuid, o.locator_ref, s.source_uuid FROM {$tables['objects']} o INNER JOIN {$tables['sources']} s ON s.id = o.source_id WHERE o.object_uuid IN ( " . self::placeholders( $uuids ) . ' )', $uuids );
			if ( null === $objects ) {
				return null;
			}
			foreach ( $objects as $object ) {
				$originals[ (string) $object['object_uuid'] ] = array(
					'source_id' => (string) $object['source_uuid'],
					'path'      => (string) $object['locator_ref'],
				);
			}
		}
		foreach ( $rows as $index => $row ) {
			$rows[ $index ]['original'] = $originals[ $row['payload']['duplicate_of']['object_uuid'] ?? '' ] ?? null;
		}
		return $rows;
	}

	/**
	 * The statement that reads proposals with their source's uuid.
	 *
	 * @param array<string,string> $tables  Table names.
	 * @param string               $columns Further columns, each after a comma.
	 */
	private static function select_rows( array $tables, string $columns = '' ): string {
		return "SELECT p.id, p.proposal_uuid, p.revision, p.proposal_state, p.proposal_kind, p.payload, s.source_uuid, r.reservation_state, r.item_id AS reservation_item_id, r.progress AS reservation_progress, r.proposal_revision AS reserved_revision{$columns} FROM {$tables['proposals']} p INNER JOIN {$tables['sources']} s ON s.id = p.source_id LEFT JOIN {$tables['reservations']} r ON r.proposal_id = p.id";
	}

	/**
	 * The condition on a proposal p of one filter of open works that a check run takes.
	 *
	 * @param string $filter to_review, check or all_open.
	 */
	public static function open_condition( string $filter ): string {
		return self::static_filters()[ $filter ];
	}

	/**
	 * The condition of each filter on a proposal p.
	 *
	 * `drafts` are the added works that wait to be published, also those whose
	 * draft is still to be made. `adding` is no filter, only a number: what the
	 * job is still to add or to publish. `by_agent` is what a check run left for a person: a correction that still
	 * stands, or a doubt. It is empty until the upgrade has made the run tables.
	 *
	 * @param array<string,string> $tables Table names.
	 * @return array<string,string>
	 */
	private function filters( array $tables ): array {
		$by_agent = $this->table_there( $tables['check_works'] )
			? "p.proposal_state = 'open' AND EXISTS (SELECT 1 FROM {$tables['check_works']} k INNER JOIN {$tables['check_runs']} n ON n.id = k.run_id WHERE k.proposal_uuid = p.proposal_uuid AND ( ( k.state = 'changed' AND INSTR( k.answer, '\"over\":true' ) = 0 ) OR ( n.state <> 'undone' AND INSTR( k.answer, '\"unsure\":' ) > 0 ) ))"
			: '1 = 0';
		$drafts   = "p.proposal_state IN ( 'accepted', 'applied' ) AND EXISTS (SELECT 1 FROM {$tables['reservations']} w LEFT JOIN {$tables['items']} i ON i.id = w.item_id WHERE w.proposal_id = p.id AND INSTR( w.progress, '\"target_item_id\"' ) = 0 AND ( ( w.reservation_state = 'reserved' AND p.proposal_kind <> 'new_version' ) OR ( w.reservation_state = 'applied' AND i.status = 'draft' ) ))";
		$adding   = "p.proposal_state = 'accepted' OR ( p.proposal_state = 'applied' AND EXISTS (SELECT 1 FROM {$tables['reservations']} w WHERE w.proposal_id = p.id AND w.reservation_state = 'applied' AND INSTR( w.progress, '\"publish\":' ) > 0) )";
		return self::static_filters() + array(
			'by_agent' => $by_agent,
			'drafts'   => $drafts,
			'adding'   => $adding,
		);
	}

	/**
	 * The filters that only proposals decide.
	 *
	 * @return array<string,string>
	 */
	private static function static_filters(): array {
		$open         = "p.proposal_state = 'open'";
		$other_format = Free_Library_Source_Work_Payload::other_format_condition( 'p.payload' );
		return array(
			'to_review'    => "{$open} AND p.proposal_kind IN ( 'new_work', 'new_version' ) AND NOT ( {$other_format} )",
			'other_format' => "{$open} AND p.proposal_kind IN ( 'new_work', 'new_version' ) AND ( {$other_format} )",
			'in_library'   => "{$open} AND p.proposal_kind = 'known_work'",
			'copies'       => "{$open} AND p.proposal_kind = 'duplicate_file'",
			'check'        => "{$open} AND INSTR( p.payload, '\"needs_check\":true' ) > 0",
			'skipped'      => "p.proposal_state = 'deferred'",
			'all_open'     => $open,
			'added'        => "p.proposal_state IN ( 'accepted', 'applied' )",
		);
	}

	/**
	 * The proposals p that an action may be taken on.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param string               $action One of ACTIONS, or await: a work to publish whose draft is not there yet.
	 */
	private static function eligible( array $tables, string $action ): string {
		$ignored = "INSTR( p.payload, '" . Free_Library_Source_Proposal_Store::IGNORED . "' )";
		// The works of a catalogue file belong to no scan and have no files to ignore or attach.
		$scanned = 'p.first_scan_id > 0';
		$rules   = array(
			'skip'      => "p.proposal_state = 'open'",
			'ignore'    => "p.proposal_state IN ( 'open', 'deferred' ) AND {$ignored} = 0 AND {$scanned}",
			'restore'   => "p.proposal_state = 'deferred'",
			'accept'    => "p.proposal_state = 'open' AND p.proposal_kind IN ( 'new_work', 'new_version', 'known_work' )",
			'attach'    => "p.proposal_state = 'open' AND p.proposal_kind IN ( 'new_work', 'known_work' ) AND {$scanned}",
			// One being taken back is not taken again.
			'take_back' => "p.proposal_state = 'applied' AND EXISTS (SELECT 1 FROM {$tables['reservations']} w WHERE w.proposal_id = p.id AND w.reservation_state = 'applied')",
			// A draft that somebody else began and that only got files from here is not this list's to publish.
			'publish'   => "p.proposal_state = 'applied' AND EXISTS (SELECT 1 FROM {$tables['reservations']} w INNER JOIN {$tables['items']} i ON i.id = w.item_id WHERE w.proposal_id = p.id AND w.reservation_state = 'applied' AND INSTR( w.progress, '\"target_item_id\"' ) = 0 AND i.status = 'draft')",
			// Its draft, or the cover of it, is still to come, or the job is about to publish it.
			'await'     => "p.proposal_state IN ( 'accepted', 'applied' ) AND EXISTS (SELECT 1 FROM {$tables['reservations']} w WHERE w.proposal_id = p.id AND ( ( w.reservation_state = 'reserved' AND p.proposal_kind <> 'new_version' ) OR ( w.reservation_state = 'applied' AND ( INSTR( w.progress, '\"cover\":\"pending\"' ) > 0 OR INSTR( w.progress, '\"publish\":' ) > 0 ) ) ) AND INSTR( w.progress, '\"target_item_id\"' ) = 0)",
		);
		// Nothing is decided about the works of a source that is being removed.
		return $rules[ $action ] . " AND NOT EXISTS (SELECT 1 FROM {$tables['sources']} q WHERE q.id = p.source_id AND q.readiness_state = 'quarantined')";
	}

	/**
	 * Restrict to one source, or to none.
	 *
	 * @param array<string,string> $tables    Table names.
	 * @param string|null          $source_id Source uuid.
	 * @return array{0:string,1:array<int,int>}|array{failure:array<string,mixed>}
	 */
	private function source_condition( array $tables, ?string $source_id ): array {
		if ( null === $source_id ) {
			return array( '1 = 1', array() );
		}
		$row = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $source_id ) );
		$id  = is_array( $row ) ? self::positive_int( $row['id'] ?? null ) : null;
		if ( null === $id ) {
			return array( 'failure' => null === $row ? self::failure( 'not_found' ) : self::failure( 'transient_failure', 'unavailable' ) );
		}
		return array( 'p.source_id = %d', array( $id ) );
	}

	/**
	 * Admit source_id, filter and search.
	 *
	 * @param array<array-key,mixed> $selection Raw fields.
	 */
	private static function valid_selection( array $selection ): bool {
		return ( null === $selection['source_id'] || self::valid_uuid( $selection['source_id'] ) )
			&& in_array( $selection['filter'], self::FILTERS, true )
			&& is_string( $selection['search'] ) && 1 === preg_match( '//u', $selection['search'] ) && mb_strlen( $selection['search'], 'UTF-8' ) <= self::MAX_SEARCH_LENGTH;
	}

	/**
	 * Index the revisions of the ticked rows.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array<string,int>|null
	 */
	private static function row_revisions( $rows ): ?array {
		if ( ! is_array( $rows ) || array() === $rows || count( $rows ) > self::MAX_ROWS ) {
			return null;
		}
		$revisions = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! self::exact_keys( $row, array( 'proposal_id', 'revision' ) ) || ! self::valid_uuid( $row['proposal_id'] ) || ! self::valid_positive_input( $row['revision'] ) ) {
				return null;
			}
			$revisions[ $row['proposal_id'] ] = (int) $row['revision'];
		}
		return $revisions;
	}

	/**
	 * The words of a search.
	 *
	 * @param string $search Valid UTF-8.
	 * @return list<string>
	 */
	private static function words( string $search ): array {
		$words = preg_split( '/[\s\x{00A0}]+/u', $search, -1, PREG_SPLIT_NO_EMPTY );
		return array_slice( is_array( $words ) ? $words : array(), 0, self::MAX_WORDS );
	}

	/**
	 * Conditions that find each word somewhere in the payload.
	 *
	 * A word is spelt as JSON holds it. The escape character is not the
	 * backslash, whose own spelling in a literal differs between databases.
	 *
	 * @param string[] $words Words.
	 * @return array{0:string,1:list<string>} Conditions, each after AND, and their values.
	 */
	private static function like( array $words ): array {
		$patterns = array();
		foreach ( $words as $word ) {
			$held       = substr( (string) json_encode( $word, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 1, -1 );
			$patterns[] = '%' . str_replace( array( '!', '%', '_' ), array( '!!', '!%', '!_' ), $held ) . '%';
		}
		return array( str_repeat( " AND p.payload LIKE %s ESCAPE '!'", count( $patterns ) ), $patterns );
	}

	/**
	 * Whether every word is in a title, an author, a file name or the folder.
	 *
	 * @param string   $payload Stored payload.
	 * @param string[] $words   Words.
	 */
	private static function has_words( string $payload, array $words ): bool {
		if ( ! $words ) {
			return true;
		}
		$data  = json_decode( $payload, true );
		$texts = array( $data['folder'] ?? '' );
		foreach ( array( $data['fields'] ?? array(), $data['edits'] ?? array() ) as $fields ) {
			$texts[] = $fields['title'] ?? '';
			foreach ( array_merge( $fields['authors'] ?? array(), $fields['contributors'] ?? array() ) as $person ) {
				$texts[] = $person['name'] ?? '';
			}
		}
		foreach ( $data['files'] ?? array() as $file ) {
			$texts[] = $file['name'] ?? '';
		}
		$text = self::fold( implode( "\n", $texts ) );
		foreach ( $words as $word ) {
			if ( false === strpos( $text, self::fold( $word ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Drop case and accents. At least as forgiving as the database, which has decided already.
	 *
	 * @param string $text Text.
	 */
	private static function fold( string $text ): string {
		if ( class_exists( 'Normalizer' ) ) {
			$text = (string) preg_replace( '/\p{Mn}+/u', '', (string) Normalizer::normalize( $text, Normalizer::FORM_D ) );
		}
		$text = function_exists( 'mb_convert_case' ) ? mb_convert_case( $text, MB_CASE_FOLD, 'UTF-8' ) : strtolower( $text );
		return strtr(
			$text,
			array(
				'ł' => 'l',
				'ø' => 'o',
				'đ' => 'd',
				'ħ' => 'h',
			)
		);
	}

	/**
	 * Clean and check what a person typed.
	 *
	 * @param mixed $edits Raw edits.
	 * @return array<string,mixed>|string Values as the payload keeps fields, a null to take an edit back; or why they are refused.
	 */
	public static function clean_edits( $edits ) {
		if ( ! is_array( $edits ) || array() === $edits || array_diff( array_keys( $edits ), self::EDITABLE ) ) {
			return 'invalid_request';
		}
		$clean = array();
		foreach ( $edits as $key => $value ) {
			if ( null === $value ) {
				$clean[ $key ] = null;
				continue;
			}
			if ( 'authors' === $key ) {
				if ( ! is_array( $value ) || count( $value ) > 50 ) {
					return 'invalid_request';
				}
				$authors = array();
				foreach ( $value as $name ) {
					$name = self::line( $name, 200 );
					if ( null === $name || '' === $name ) {
						return 'invalid_request';
					}
					$authors[] = array( 'name' => $name );
				}
				$clean[ $key ] = $authors;
				continue;
			}
			$text = self::line(
				$value,
				array(
					'title'        => 500,
					'published'    => 32,
					'language'     => 35,
					'isbn'         => 64,
					'doi'          => 512,
					'item_type'    => 64,
					'publisher'    => 500,
					'series'       => 500,
					'series_index' => 32,
				)[ $key ]
			);
			if ( null === $text || ( 'title' === $key && '' === $text ) ) {
				return 'invalid_request';
			}
			if ( '' !== $text && 'isbn' === $key ) {
				$text = Free_Library_Bibliographic_Identifiers::isbn13( $text );
			} elseif ( '' !== $text && 'doi' === $key ) {
				$text = Free_Library_Bibliographic_Identifiers::doi( $text );
			} elseif ( '' !== $text && 'item_type' === $key && ! in_array( $text, self::ITEM_TYPES, true ) ) {
				$text = null;
			}
			if ( null === $text ) {
				return in_array( $key, array( 'isbn', 'doi' ), true ) ? 'invalid_' . $key : 'invalid_request';
			}
			$clean[ $key ] = $text;
		}
		return $clean;
	}

	/**
	 * One line of text, as the metadata reader makes it, refused rather than cut.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $length Most characters.
	 */
	private static function line( $value, int $length ): ?string {
		if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
			return null;
		}
		$text = Free_Library_Source_File_Metadata::clean( $value, $length + 1 );
		return mb_strlen( $text, 'UTF-8' ) > $length ? null : $text;
	}

	/**
	 * The store's tables once the schema is verified.
	 *
	 * @return array<string,string>|array{failure:array<string,mixed>}
	 */
	private function ready_tables(): array {
		$failure = $this->schema_ready();
		if ( null !== $failure || $this->rollback_unconfirmed ) {
			return array( 'failure' => $failure ?? self::failure( 'rollback_unconfirmed', 'unavailable' ) );
		}
		return array(
			'sources'      => $this->table_prefix . 'catalogue_sources',
			'objects'      => $this->table_prefix . 'source_objects',
			'analyses'     => $this->table_prefix . 'source_object_analyses',
			'proposals'    => $this->table_prefix . 'source_proposals',
			'members'      => $this->table_prefix . 'source_proposal_objects',
			'ignores'      => $this->table_prefix . 'source_ignores',
			'reservations' => $this->table_prefix . 'source_apply_reservations',
			'items'        => $this->table_prefix . 'items',
			'check_runs'   => $this->table_prefix . 'check_runs',
			'check_works'  => $this->table_prefix . 'check_works',
		);
	}

	/**
	 * A list of string placeholders.
	 *
	 * @param string[] $values Values.
	 */
	private static function placeholders( array $values ): string {
		return implode( ', ', array_fill( 0, count( $values ), '%s' ) );
	}

	/**
	 * Construct a success envelope.
	 *
	 * @param array<string,mixed> $values Result of the operation.
	 * @return array<string,mixed>
	 */
	private static function success( array $values ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
		) + $values + array( 'reason_code' => 'accepted' );
	}

	/**
	 * Construct a bounded failure envelope without a payload.
	 *
	 * @param string $reason Reason.
	 * @param string $state  State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'reason_code'    => $reason,
		);
	}
}

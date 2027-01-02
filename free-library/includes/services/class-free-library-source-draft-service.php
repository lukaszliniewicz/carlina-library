<?php
/**
 * Make the draft of one accepted work, or take it back.
 *
 * The item, its versions, their links, the reservation and the proposal change
 * in one transaction, so whatever fails on the way leaves nothing behind. The
 * work is done as the owner of its source, or as the person who decided when
 * the source is everybody's, and creating a draft tells nobody.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Origins', false ) ) {
	require_once __DIR__ . '/class-free-library-origins.php';
}

if ( ! class_exists( 'Free_Library_Source_Apply_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-apply-store.php';
}

if ( ! class_exists( 'Free_Library_Source_Link_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-link-store.php';
}

if ( ! class_exists( 'Free_Library_Source_Lookup_Rules', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-lookup-rules.php';
}

if ( ! class_exists( 'Free_Library_Own_Works', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
}

if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once __DIR__ . '/class-free-library-source-owners.php';
}

/**
 * One work at a time.
 *
 * @phpstan-type Work array{id:int,state:string,item_id:int,actor:int,progress:array<string,mixed>,proposal:array{id:int,uuid:string,state:string,kind:string,source_id:int,source_uuid:string,payload:array<string,mixed>,removing:bool}}
 */
final class Free_Library_Source_Draft_Service {
	/** Reading formats first: the first file of an item without a main one is its main file. */
	const FORMAT_ORDER = array(
		'epub' => 0,
		'pdf'  => 1,
	);

	/** Failed attempts after which a work is given up. */
	const MAX_ATTEMPTS = 5;

	/** Room for an identifier in the items table. */
	const MAX_IDENTIFIER_LENGTH = 50;

	/** Refusals that say "not now" rather than "never". */
	const PASSING_STATUSES = array( 409, 423, 429 );

	/**
	 * Ports by name.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture the ports.
	 *
	 * Objects: store (apply store), writer (item write service), media (media
	 * service), links (link store), matcher (catalogue work matcher), covers
	 * (source cover service). Callables: may (account: may manage sources and
	 * create items), may_edit (account, item id), preview (image bytes to a
	 * staged path), discard (paths of a cover that is no longer needed),
	 * lock_item (item id, returns the release or null), marks (item id, the marks
	 * of its details), owner (source uuid, returns its owner or 0), may_own
	 * (account, whether it may own a source). Flag: announce, whether a new item
	 * starts with "post to activity".
	 *
	 * @param array<string,mixed> $ports Ports.
	 */
	public function __construct( array $ports ) {
		$this->ports = $ports;
	}

	/**
	 * Do what one reservation waits for, and count the attempt if it failed.
	 *
	 * @param int $reservation_id Reservation.
	 * @return array{state:'done'|'skipped'|'retry'|'unfinished',reason:string} `skipped` when it has
	 *         moved on; `unfinished` when the draft was made, and its cover or its publication is still to come.
	 */
	public function run( int $reservation_id ): array {
		try {
			$work = $this->ports['store']->read( $reservation_id );
			if ( ! $work ) {
				return false === $work ? self::retry( 'read_failed' ) : self::outcome( 'skipped' );
			}
			$outcome = $this->attempt( $work );
			if ( 'retry' === $outcome['state'] && in_array( $work['state'], array( 'reserved', 'withdrawing' ), true ) ) {
				return $this->count_failure( $work, $outcome['reason'] );
			}
			if ( 'done' !== $outcome['state'] || 'withdrawing' === $work['state'] ) {
				return $outcome;
			}
			$published = $this->publish_wished( $reservation_id );
			return 'retry' === $published['state'] && 'reserved' === $work['state'] ? array_merge( $published, array( 'state' => 'unfinished' ) ) : $published;
		} catch ( Throwable $exception ) {
			$this->ports['store']->cancel();
			return self::retry( 'work_failed' );
		}
	}

	/**
	 * Publish the draft item of an added work, as a save in its editor would:
	 * through the item write service, under the item's lock and at the revision
	 * read there. It tells nobody.
	 *
	 * @param int    $actor       Who asked to publish.
	 * @param int    $item_id     Item.
	 * @param string $source_uuid Source of the work, or empty to find it by the item.
	 * @return bool False when it is no draft, may not be edited by the writer, is busy, or the save was refused.
	 */
	public function publish( int $actor, int $item_id, string $source_uuid = '' ): bool {
		// Many are waiting: one that is busy is left for the next time.
		$release = call_user_func( $this->ports['lock_item'], $item_id, 0 );
		if ( null === $release ) {
			return false;
		}
		try {
			if ( '' === $source_uuid && method_exists( $this->ports['store'], 'item_source' ) ) {
				$source_uuid = (string) ( $this->ports['store']->item_source( $item_id ) ?? '' );
			}
			$owner    = '' === $source_uuid ? 0 : $this->owner_of( $source_uuid );
			$writer   = $owner > 0 ? $owner : $actor;
			$previous = (int) get_current_user_id();
			wp_set_current_user( $writer );
			try {
				$item = $this->ports['store']->item( $item_id );
				if ( ! is_array( $item ) || 'draft' !== $item['status'] || true !== call_user_func( $this->ports['may_edit'], $writer, $item_id ) ) {
					return false;
				}
				$data = array(
					'status'            => 'publish',
					// A draft of this job asks to be posted to activity when it is published: hundreds at once must not.
					'post_to_activity'  => 0,
					'expected_revision' => (int) $item['content_revision'],
				);
				// The writer unslashes what it keeps, stored texts included.
				foreach ( array( 'title', 'description', 'submission_reason' ) as $key ) {
					if ( is_string( $item[ $key ] ?? null ) ) {
						$data[ $key ] = wp_slash( $item[ $key ] );
					}
				}
				if ( ! is_wp_error( $this->ports['writer']->update_item( $item_id, $data ) ) ) {
					return true;
				}
				// The writer also reports what went wrong after the save.
				$item = $this->ports['store']->item( $item_id );
				return is_array( $item ) && 'publish' === $item['status'];
			} finally {
				wp_set_current_user( $previous );
			}
		} finally {
			$release();
		}
	}

	/**
	 * Try one work, as the person who decided.
	 *
	 * @param array<string,mixed> $work Work.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'skipped'|'retry'|'unfinished',reason:string}
	 */
	private function attempt( array $work ): array {
		try {
			$actor = $work['actor'];
			// An account that was deleted holds no right.
			if ( ! get_userdata( $actor ) || true !== call_user_func( $this->ports['may'], $actor ) ) {
				return $this->without_actor( $work );
			}
			$owner = $this->owner( $work );
			if ( $owner > 0 && 'reserved' === $work['state'] && ( ! get_userdata( $owner ) || ! $this->may_own( $owner ) ) ) {
				return $this->give_back( $work['id'], 'owner' );
			}
			$writer   = $owner > 0 ? $owner : $actor;
			$previous = (int) get_current_user_id();
			wp_set_current_user( $writer );
			try {
				if ( 'reserved' === $work['state'] ) {
					return $this->apply( $work );
				}
				if ( 'withdrawing' === $work['state'] ) {
					return $this->withdraw( $work );
				}
				if ( 'applied' === $work['state'] && 'pending' === ( $work['progress']['cover'] ?? null ) ) {
					return $this->cover( $work );
				}
				// A run that died after making it left it to be published.
				return self::outcome( 'applied' === $work['state'] && isset( $work['progress']['publish'] ) ? 'done' : 'skipped' );
			} finally {
				wp_set_current_user( $previous );
			}
		} catch ( Throwable $exception ) {
			$this->ports['store']->cancel();
			return self::retry( 'work_failed' );
		}
	}

	/**
	 * Count a failed attempt, after its rollback, and give the work up after
	 * the last one, so that it cannot hold up the others for good.
	 *
	 * The write also puts the work behind those that wait. If it fails too, the
	 * database is the trouble and nothing is counted.
	 *
	 * @param array<string,mixed> $work   Work as it was tried.
	 * @param string              $reason Why the attempt failed.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'retry'|'unfinished',reason:string} `done` when the work is given up.
	 */
	private function count_failure( array $work, string $reason ): array {
		$given_up = false;
		$counted  = $this->settle(
			$work['id'],
			$work['state'],
			function ( array $locked ) use ( &$given_up ): bool {
				$store    = $this->ports['store'];
				$progress = $locked['progress'];
				$attempts = (int) ( $progress['attempts'] ?? 0 ) + 1;
				if ( $attempts < self::MAX_ATTEMPTS ) {
					return $store->save_reservation( $locked['id'], $locked['state'], $locked['item_id'], array_merge( $progress, array( 'attempts' => $attempts ) ) );
				}
				$given_up = true;
				unset( $progress['attempts'] );
				if ( 'reserved' === $locked['state'] ) {
					return $store->save_proposal( $locked['proposal']['id'], 'open' )
						&& $store->save_reservation( $locked['id'], 'returned', 0, array( 'reason' => 'failed' ) );
				}
				return $store->save_reservation( $locked['id'], 'applied', $locked['item_id'], array_merge( $progress, array( 'reason' => 'failed' ) ) )
					&& $store->save_proposal( $locked['proposal']['id'], 'applied' );
			}
		);
		if ( 'skipped' === $counted['state'] ) {
			// It moved before it failed, as when the draft was made and the cover
			// threw: the next slice looks at what is left of it.
			return array(
				'state'  => 'unfinished',
				'reason' => $reason,
			);
		}
		if ( 'done' === $counted['state'] && $given_up ) {
			return $counted;
		}
		return self::retry( $reason );
	}

	/**
	 * Settle a work whose person may no longer do it.
	 *
	 * @param array<string,mixed> $work Work.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function without_actor( array $work ): array {
		if ( 'reserved' === $work['state'] ) {
			return $this->give_back( $work['id'], 'actor' );
		}
		if ( 'withdrawing' === $work['state'] ) {
			return $this->leave( $work['id'], 'actor' );
		}
		return 'pending' === ( $work['progress']['cover'] ?? null ) ? $this->covered( $work, 'none', null ) : self::outcome( 'done' );
	}

	/**
	 * The owner of the source of a work.
	 *
	 * @param array<string,mixed> $work Work.
	 * @phpstan-param Work $work
	 */
	private function owner( array $work ): int {
		return $this->owner_of( (string) $work['proposal']['source_uuid'] );
	}

	/**
	 * The owner of a source, or 0 when it is everybody's.
	 *
	 * @param string $source_uuid Source UUID.
	 */
	private function owner_of( string $source_uuid ): int {
		if ( ! isset( $this->ports['owner'] ) || '' === $source_uuid ) {
			return 0;
		}
		return max( 0, (int) call_user_func( $this->ports['owner'], $source_uuid ) );
	}

	/**
	 * Whether an owner may still keep a source.
	 *
	 * @param int $owner Account.
	 */
	private function may_own( int $owner ): bool {
		return ! isset( $this->ports['may_own'] ) || true === call_user_func( $this->ports['may_own'], $owner );
	}

	/**
	 * Publish a draft that somebody asked for before it was made, as the writer.
	 *
	 * Whoever may not publish it, or a draft that is refused a few times, leaves
	 * it a draft that says so.
	 *
	 * @param int $reservation_id Reservation.
	 * @return array{state:'done'|'skipped'|'retry'|'unfinished',reason:string}
	 */
	private function publish_wished( int $reservation_id ): array {
		$work = $this->ports['store']->read( $reservation_id );
		if ( ! is_array( $work ) || 'applied' !== $work['state'] || ! isset( $work['progress']['publish'] ) || 'pending' === ( $work['progress']['cover'] ?? null ) ) {
			return false === $work ? self::retry( 'read_failed' ) : self::outcome( 'done' );
		}
		$actor     = (int) $work['progress']['publish'];
		$allowed   = get_userdata( $actor ) && true === call_user_func( $this->ports['may'], $actor );
		$published = false;
		if ( $allowed ) {
			try {
				$published = $this->publish( $actor, $work['item_id'], (string) $work['proposal']['source_uuid'] );
			} catch ( Throwable $exception ) {
				$published = false;
			}
		}
		$item  = $published ? null : $this->ports['store']->item( $work['item_id'] );
		$left  = is_array( $item ) && 'draft' === $item['status'];
		$again = false;
		// Somebody published or deleted it meanwhile, or the database is the trouble.
		$settled = false === $item ? self::retry( 'read_failed' ) : $this->settle(
			$reservation_id,
			'applied',
			function ( array $locked ) use ( $allowed, $left, &$again ): bool {
				$progress = $locked['progress'];
				$attempts = (int) ( $progress['attempts'] ?? 0 ) + 1;
				$again    = $left && $allowed && $attempts < self::MAX_ATTEMPTS;
				if ( $again ) {
					$progress['attempts'] = $attempts;
				} else {
					unset( $progress['publish'], $progress['attempts'] );
					if ( $left ) {
						$progress['reason'] = 'not_published';
					}
				}
				return $this->ports['store']->save_reservation( $locked['id'], 'applied', $locked['item_id'], $progress );
			}
		);
		return 'done' === $settled['state'] && $again ? self::retry( 'not_published' ) : $settled;
	}

	/**
	 * Make the draft, or add the files to an item, in one transaction.
	 *
	 * @param array<string,mixed> $work Work.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'skipped'|'retry'|'unfinished',reason:string}
	 */
	private function apply( array $work ): array {
		$store = $this->ports['store'];
		if ( ! $store->begin() ) {
			return self::retry( 'transaction_failed' );
		}
		$release = null;
		$result  = null;
		try {
			$locked = $store->read( $work['id'] );
			if ( false === $locked ) {
				$result = array( 'retry' => 'read_failed' );
			} elseif ( null === $locked || 'reserved' !== $locked['state'] || 'accepted' !== $locked['proposal']['state'] || $locked['proposal']['removing'] ) {
				$result = array( 'skip' => true );
			} else {
				$result = $this->make( $locked, $release );
			}
			if ( isset( $result['made'] ) && ! $store->finish() ) {
				$result = array( 'retry' => 'commit_failed' );
			}
		} finally {
			// Anything not committed is undone, also after an exception.
			if ( ! isset( $result['made'] ) && $store->cancel() ) {
				$this->forget_cache_version();
			}
			if ( is_callable( $release ) ) {
				call_user_func( $release );
			}
		}
		if ( isset( $result['made'] ) ) {
			free_library_bump_public_cache_version();
			// The cover follows at once; a run that dies here finds it still pending.
			$applied = $store->read( $work['id'] );
			if ( ! is_array( $applied ) || 'pending' !== ( $applied['progress']['cover'] ?? null ) ) {
				return self::outcome( 'done' );
			}
			$covered = $this->cover( $applied );
			return 'retry' === $covered['state'] ? array(
				'state'  => 'unfinished',
				'reason' => $covered['reason'],
			) : $covered;
		}
		if ( isset( $result['retry'] ) ) {
			return self::retry( $result['retry'] );
		}
		return isset( $result['skip'] ) ? self::outcome( 'skipped' ) : $this->give_back( $work['id'], $result['return'], $result['matches'] ?? null );
	}

	/**
	 * The writes of one work, inside its transaction.
	 *
	 * @param array<string,mixed> $work    Locked work.
	 * @param callable|null       $release Set to what releases the item's lock.
	 * @phpstan-param Work $work
	 * @return array<string,mixed> `made`; or `return` with a reason; or `retry` with one.
	 */
	private function make( array $work, ?callable &$release ): array {
		$store   = $this->ports['store'];
		$payload = $work['proposal']['payload'];
		$kind    = $work['proposal']['kind'];
		$files   = $store->files( $work['proposal']['id'] );
		if ( null === $files ) {
			return array( 'retry' => 'read_failed' );
		}
		// A work of a catalogue file came without files. A scanned one whose files are gone did not.
		$fileless = array() === $files && isset( $payload['record'] ) && array() === ( $payload['files'] ?? array() );
		if ( ! $fileless && ( array() === $files || ! self::as_accepted( $files, $payload['files'] ?? array() ) ) ) {
			return array( 'return' => 'files_changed' );
		}
		$usable = self::usable( $files, $payload['files'] ?? array() );
		if ( ! $fileless && array() === $usable ) {
			return array( 'return' => 'no_usable_file' );
		}
		$fields = array_merge( $payload['fields'], $payload['edits'] ?? array() );
		$target = (int) ( $work['progress']['target_item_id'] ?? ( 'new_version' === $kind ? $payload['item_id'] : 0 ) );
		$owner  = $this->owner( $work );
		$writer = $owner > 0 ? $owner : (int) $work['actor'];

		if ( 0 === $target && 'new_work' === $kind ) {
			$matched = $fields;
			// An edited ISBN is one text, where the files may state several.
			$matched['isbn'] = array_values( array_filter( (array) ( $fields['isbn'] ?? array() ) ) );
			$matches         = $this->ports['matcher']->match(
				array(
					array(
						'fields'     => $matched,
						'file_title' => $payload['file_title'],
					),
				),
				Free_Library_Own_Works::are_kept() ? $owner : null
			);
			if ( null === $matches ) {
				return array( 'retry' => 'match_failed' );
			}
			// A title alone may be another book's, as when the folder was grouped.
			if ( array_diff( array_column( $matches[0], 'reason' ), array( 'title' ) ) ) {
				return array(
					'return'  => 'known_now',
					'matches' => $matches[0],
				);
			}
		}

		if ( $target > 0 ) {
			$release = call_user_func( $this->ports['lock_item'], $target );
			if ( null === $release ) {
				return array( 'retry' => 'item_busy' );
			}
			$item = $store->item( $target );
			if ( false === $item ) {
				return array( 'retry' => 'read_failed' );
			}
			if ( null === $item || true !== call_user_func( $this->ports['may_edit'], $writer, $target ) ) {
				return array( 'return' => 'refused' );
			}
			$item_id = $target;
		} else {
			$data = $this->item_data( $fields, $payload, $owner );
			if ( 'audiobook' === $data['type_slug'] ) {
				$known = $store->has_type( 'audiobook' );
				if ( null === $known ) {
					return array( 'retry' => 'read_failed' );
				}
				// Somebody may do without that type.
				$data['type_slug'] = $known ? 'audiobook' : 'book';
			}
			$item_id = $this->ports['writer']->create_item_without_provider_folder( $data );
			if ( is_wp_error( $item_id ) ) {
				$status = self::status( $item_id );
				return $status >= 400 && $status < 500 ? array( 'return' => 'refused' ) : array( 'retry' => 'item_write_failed' );
			}
			// Nothing more is written if the item write ended the transaction.
			if ( ! $store->intact() ) {
				return array( 'retry' => 'transaction_lost' );
			}
		}

		$item     = $store->item( (int) $item_id );
		$existing = $store->versions( (int) $item_id );
		if ( ! is_array( $item ) || null === $existing ) {
			return array( 'retry' => 'read_failed' );
		}
		$source = $store->source_names( $work['proposal']['source_id'] );
		if ( null === $source ) {
			return array( 'retry' => 'read_failed' );
		}
		$has_main = false;
		foreach ( $existing as $version ) {
			$has_main = $has_main || ( 'main' === $version['version_role'] && ! empty( $version['is_primary'] ) );
		}
		// A file of an item whose source was removed takes its old place, and is not added beside it.
		$unlinked = $target > 0 ? $store->unlinked( $target ) : array();
		if ( null === $unlinked ) {
			return array( 'retry' => 'read_failed' );
		}
		$places = self::places( $usable, $existing, $unlinked );
		$added  = array();
		$taken  = array();
		foreach ( $usable as $index => $file ) {
			$old        = $places[ $index ] ?? null;
			$version_id = null !== $old ? (int) $old['id'] : $store->add_version(
				array(
					'item_id'           => (int) $item_id,
					'author_id'         => $writer,
					'file_type'         => $file['file_type'],
					'original_filename' => $file['name'],
					'language_code'     => free_library_normalize_language_code( $item['language_code'], 'und' ),
					'is_primary'        => $has_main ? 0 : 1,
					'date_created'      => current_time( 'mysql' ),
				)
			);
			if ( null === $version_id ) {
				return array( 'retry' => 'version_write_failed' );
			}
			$link = $this->ports['links']->create(
				array(
					'item_id'          => (int) $item_id,
					'item_version_id'  => $version_id,
					'source_id'        => $work['proposal']['source_id'],
					'source_object_id' => $file['object_id'],
					'link_mode'        => 'in_place',
					'evidence'         => $file['evidence'],
					'actor'            => $work['actor'],
				)
			);
			if ( 'ok' !== ( $link['state'] ?? null ) ) {
				return array( 'retry' => 'link_write_failed' );
			}
			$uuid = $link['link']['link_uuid'];
			// A version that takes a file again keeps its earlier record beside the new one.
			if ( ! Free_Library_Origins::record_file( $version_id, self::file_origin( $file, $work, $source['label'] ), null !== $old ) ) {
				return array( 'retry' => 'origin_write_failed' );
			}
			if ( null === $old ) {
				if ( ! $store->set_version_link( $version_id, $uuid ) ) {
					return array( 'retry' => 'link_write_failed' );
				}
				$has_main = true;
				$added[]  = $version_id;
				continue;
			}
			if ( ! $store->set_version_file( $version_id, $uuid, hash( 'sha256', 'source_object:' . $uuid ), $file['name'] ) ) {
				return array( 'retry' => 'link_write_failed' );
			}
			// What the version had, for taking this back.
			$taken[] = array(
				'id'    => $version_id,
				'link'  => $uuid,
				'value' => (string) $old['source_value'],
				'hash'  => (string) $old['source_hash'],
				'name'  => (string) $old['original_filename'],
			);
		}
		if ( array_filter( $usable, array( Free_Library_Source_Recording_Grouper::class, 'is_recording' ) ) && ! $store->join_recordings( (int) $item_id, $work['proposal']['source_id'], array_merge( $added, array_column( $taken, 'id' ) ) ) ) {
			return array( 'retry' => 'version_write_failed' );
		}

		$progress = array(
			// Only a draft made here gets a cover: nothing else about an existing item changes.
			'cover'            => 0 === $target && ! empty( $payload['cover'] ) ? 'pending' : 'none',
			'content_revision' => (int) $item['content_revision'],
			'version_ids'      => $added,
		);
		if ( $target > 0 ) {
			$progress['target_item_id'] = $target;
		} elseif ( isset( $work['progress']['publish'] ) ) {
			// Asked for before the draft was there.
			$progress['publish'] = (int) $work['progress']['publish'];
		}
		if ( $taken ) {
			$progress['taken'] = $taken;
		}
		// An item that was there keeps what is known of its details.
		if ( 0 === $target ) {
			$written = $this->record_details( (int) $item_id, $work, $source );
			if ( null !== $written ) {
				return array( 'retry' => $written );
			}
		}
		if ( ! $store->save_reservation( $work['id'], 'applied', (int) $item_id, $progress ) || ! $store->save_proposal( $work['proposal']['id'], 'applied' ) ) {
			return array( 'retry' => 'state_write_failed' );
		}
		return array( 'made' => true );
	}

	/**
	 * Where a file of a source came from, as its version's record keeps it.
	 *
	 * @param array<string,mixed> $file  Usable file.
	 * @param array<string,mixed> $work  Work.
	 * @param string              $label Label of the source.
	 * @phpstan-param Work $work
	 * @return array<string,mixed>
	 */
	private static function file_origin( array $file, array $work, string $label ): array {
		$origin = array(
			'route'      => 'source',
			'place'      => $label,
			'name'       => $file['name'],
			'user_id'    => $work['actor'],
			'size_bytes' => $file['evidence']['size_bytes'],
			'facts'      => array_filter(
				array(
					'folder'   => (string) ( $work['proposal']['payload']['folder'] ?? '' ),
					'modified' => null === $file['modified_at'] ? '' : str_replace( ' ', 'T', $file['modified_at'] ) . 'Z',
				),
				static fn( string $value ): bool => '' !== $value
			),
		);
		if ( ! Free_Library_Source_Link_Store::by_samples( $file['evidence'] ) ) {
			$origin['content_hash'] = 'xxh128:' . $file['evidence']['full_hash'];
		}
		return $origin;
	}

	/**
	 * Keep where the details of a new item came from.
	 *
	 * @param int                              $item_id Item.
	 * @param array<string,mixed>              $work    Work.
	 * @param array{label:string,list:string}  $source  Names of the source.
	 * @phpstan-param Work $work
	 * @return string|null Why it has to be tried again, or null when it is written.
	 */
	private function record_details( int $item_id, array $work, array $source ): ?string {
		$payload = $work['proposal']['payload'];
		$edits   = $payload['edits'] ?? array();
		$fields  = array_merge( $payload['fields'], $edits );
		$origins = array();
		$agents  = array();
		if ( $edits && isset( $this->ports['checks'] ) ) {
			$uuid   = (string) $work['proposal']['uuid'];
			$made   = $this->ports['checks']->made_by_agent(
				array(
					array(
						'proposal_id' => $uuid,
						'payload'     => $payload,
					),
				)
			);
			$agents = $made[ $uuid ]['fields'] ?? array();
		}
		foreach ( $fields as $field => $value ) {
			if ( '' !== $value && null !== $value && array() !== $value ) {
				$origins[ $field ] = array_key_exists( $field, $edits ) ? ( in_array( $field, $agents, true ) ? 'agent' : 'entered' ) : (string) ( $payload['origins'][ $field ] ?? '' );
			}
		}
		$facts  = array( 'fields' => array_filter( $origins ) );
		if ( isset( $this->ports['marks'] ) ) {
			// So that a later look can tell whether a detail is still the one that came from here.
			$facts['marks'] = array_intersect_key( call_user_func( $this->ports['marks'], $item_id ), $facts['fields'] + ( isset( $facts['fields']['series'] ) ? array( 'container' => true ) : array() ) );
		}
		$looked = array_keys( $origins, Free_Library_Source_Lookup_Rules::ORIGIN, true );
		if ( $looked ) {
			$answers = $this->ports['store']->found_lookups( Free_Library_Source_Lookup_Rules::identifiers( $payload['fields'] ) );
			if ( null === $answers ) {
				return 'read_failed';
			}
			$answer = self::answer_used( $answers, $payload, $fields, $looked );
			if ( $answer ) {
				$facts['lookups'] = array(
					array(
						'provider' => (string) $answer['provider'],
						'at'       => str_replace( ' ', 'T', (string) $answer['looked_up_at'] ) . 'Z',
					),
				);
			}
		}
		$list    = isset( $payload['record'] );
		$written = Free_Library_Origins::record_details(
			$item_id,
			array(
				'route'   => $list ? 'list' : 'source',
				'place'   => $list ? '' : $source['label'],
				'name'    => $list ? $source['list'] : '',
				'user_id' => $work['actor'],
				'facts'   => $facts,
			)
		);
		return $written ? null : 'origin_write_failed';
	}

	/**
	 * The answer that gave a draft its details, or null when that cannot be told.
	 *
	 * Another may be of a different book, from a series list, and have the same
	 * publisher. So the values must be there and the answer must count for this
	 * work, as when it was used. An answer that replaced what it was compared with
	 * is known by the values alone, if no other has them.
	 *
	 * @param list<array<string,mixed>> $answers Answers for the identifiers, in the order they are asked for.
	 * @param array<string,mixed>       $payload Payload of the work.
	 * @param array<string,mixed>       $fields  Fields of the draft.
	 * @param list<string>              $looked  Fields that came from a lookup.
	 * @return array<string,mixed>|null
	 */
	private static function answer_used( array $answers, array $payload, array $fields, array $looked ): ?array {
		$with_values = array();
		foreach ( $answers as $answer ) {
			$record = (array) json_decode( (string) $answer['record'], true );
			if ( ! self::gave( $record, $fields, $looked ) ) {
				continue;
			}
			if ( null !== Free_Library_Source_Lookup_Rules::agreement( $payload, $record ) ) {
				return $answer;
			}
			$with_values[] = $answer;
		}
		return 1 === count( $with_values ) ? $with_values[0] : null;
	}

	/**
	 * Whether a lookup's record holds the values that a lookup filled in. They all come from one.
	 *
	 * @param array<array-key,mixed> $record Record of an answer.
	 * @param array<string,mixed>    $fields Fields of the draft.
	 * @param list<string>           $looked Fields that came from a lookup.
	 */
	private static function gave( array $record, array $fields, array $looked ): bool {
		foreach ( $looked as $field ) {
			$theirs = $record[ $field ] ?? null;
			if ( 'authors' === $field ) {
				$same = (bool) array_intersect( array_column( $fields[ $field ], 'name' ), (array) $theirs );
			} elseif ( 'title' === $field ) {
				// The subtitle may have been joined to it.
				$same = is_string( $theirs ) && '' !== $theirs && 0 === strpos( (string) $fields[ $field ], $theirs );
			} else {
				$same = $theirs === $fields[ $field ];
			}
			if ( ! $same ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The item as the editor would send it for a new draft.
	 *
	 * @param array<string,mixed> $fields  Fields as corrected.
	 * @param array<string,mixed> $payload Payload of the work.
	 * @param int                 $owner   Owner of the source, or 0 for everybody's.
	 * @return array<string,mixed>
	 */
	private function item_data( array $fields, array $payload, int $owner = 0 ): array {
		$edits = $payload['edits'] ?? array();
		$type  = array_key_exists( 'item_type', $edits ) && '' !== $edits['item_type'] ? $edits['item_type'] : $payload['item_type'];
		$doi   = (string) ( $fields['doi'] ?? '' );
		$isbn  = (array) ( $fields['isbn'] ?? array() );
		$text  = static fn( string $key ): string => (string) ( $fields[ $key ] ?? '' );
		// The library has no series field; the title of the larger work is where one belongs.
		$series = $text( 'series' );
		if ( '' !== $series && '' !== $text( 'series_index' ) ) {
			$series .= ', ' . $text( 'series_index' );
		}
		// For an article that larger work is its periodical or book.
		if ( 'article' === $type && '' !== $text( 'container' ) ) {
			$series = $text( 'container' );
		}
		$data = array(
			// The writer unslashes, as for a request.
			'title'            => wp_slash( $text( 'title' ) ),
			'description'      => wp_slash( $text( 'description' ) ),
			'status'           => 'draft',
			'visibility'       => 'public',
			'access_level'     => 'default',
			'post_to_activity' => empty( $this->ports['announce'] ) ? 0 : 1,
			'date_display'     => $text( 'published' ),
			'language_code'    => free_library_normalize_language_code( $text( 'language' ), 'und' ),
			'publisher'        => $text( 'publisher' ),
			'container_title'  => $series,
			'identifier_1'     => (string) ( $isbn[0] ?? '' ),
			// A longer one would keep the item from being saved at all.
			'identifier_2'     => strlen( $doi ) > self::MAX_IDENTIFIER_LENGTH ? '' : $doi,
			'type_slug'        => $type ? $type : ( '' === $doi ? 'book' : 'article' ),
		);
		foreach ( array(
			'part_detail_1' => 'volume',
			'part_detail_2' => 'issue',
			'extent'        => 'pages',
		) as $column => $key ) {
			if ( '' !== $text( $key ) ) {
				$data[ $column ] = mb_substr( $text( $key ), 0, self::MAX_IDENTIFIER_LENGTH, 'UTF-8' );
			}
		}
		$extra = array_filter(
			array(
				'edition'              => $text( 'edition' ),
				'place_of_publication' => $text( 'place' ),
			),
			static fn( string $value ): bool => '' !== $value
		);
		if ( $extra ) {
			$data['extra_data'] = $extra;
		}
		$authors = array_map( static fn( array $author ): array => array( 'name' => $author['name'] ), $fields['authors'] ?? array() );
		$authors = array_merge( $authors, $fields['contributors'] ?? array() );
		if ( $authors ) {
			$data['authors'] = $authors;
		}
		if ( ! empty( $fields['tags'] ) ) {
			$data['tags'] = $fields['tags'];
		}
		if ( $owner > 0 ) {
			// As the form stores a new private work of one's own: kept to the owner, listed nowhere, and no word of it in activity.
			$data['visibility']       = 'private';
			$data['is_unlisted']      = 1;
			$data['access_level']     = 'default';
			$data['post_to_activity'] = 0;
		}
		return $data;
	}

	/**
	 * Whether the files are still those that somebody accepted.
	 *
	 * An accepted work is not grouped again, so a file that changed and was analysed since
	 * would get the title and the authors of what it held before.
	 *
	 * @param list<array<string,mixed>> $files  Files as they are now.
	 * @param list<array<string,mixed>> $listed Files as the proposal lists them.
	 */
	private static function as_accepted( array $files, array $listed ): bool {
		$sizes = array_column( $listed, 'size_bytes', 'object_uuid' );
		foreach ( $files as $file ) {
			if ( ! $file['as_seen'] || ( $sizes[ $file['object_uuid'] ] ?? null ) !== $file['evidence']['size_bytes'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The files the item editor would take, in the order they are attached.
	 *
	 * A file whose analysis gave no fingerprint is left out too: nothing could
	 * later tell whether it is still the same file. So is a recording whose length
	 * nobody knows: it has no place among the others.
	 *
	 * @param list<array<string,mixed>> $files  Files as they are now.
	 * @param list<array<string,mixed>> $listed Files as the proposal lists them.
	 * @return list<array{object_id:int,evidence:array<string,mixed>,name:string,file_type:string,format:string,metadata:array<string,mixed>,modified_at:?string}>
	 */
	private static function usable( array $files, array $listed ): array {
		$listed  = array_column( $listed, null, 'object_uuid' );
		$allowed = Free_Library_Local_Storage::allowed_extensions();
		$usable  = array();
		$order   = array();
		$audio   = array();
		foreach ( $files as $file ) {
			$entry  = $listed[ $file['object_uuid'] ] ?? null;
			$format = (string) ( $entry['format'] ?? '' );
			if ( null === $entry || ! in_array( $format, $allowed, true ) || null === $file['evidence']['sample_fingerprint'] || null === $file['evidence']['size_bytes'] ) {
				continue;
			}
			$extension = (string) pathinfo( $entry['name'], PATHINFO_EXTENSION );
			$found     = array(
				'object_id'   => $file['object_id'],
				'evidence'    => $file['evidence'],
				'modified_at' => $file['modified_at'],
				'name'        => (string) $entry['name'],
				'file_type'   => strtolower( $extension ) === $format ? $extension : $format,
				'format'      => $format,
				'metadata'    => $file['metadata'],
			);
			if ( ! Free_Library_Source_Recording_Grouper::is_recording( $found ) ) {
				$usable[] = $found;
				$order[]  = array( self::FORMAT_ORDER[ $format ] ?? 2, (string) $entry['name'] );
			} elseif ( isset( $file['metadata']['duration'] ) ) {
				$audio[] = $found;
			}
		}
		array_multisort( $order, $usable );
		return array_merge( $usable, Free_Library_Source_Recording_Grouper::in_order( $audio ) );
	}

	/**
	 * Which files of a work take over which versions without a link: a main file of
	 * the same format, one with the same name first. No version is taken twice, and
	 * one that was heard as part of a recording only by a file of its name.
	 *
	 * @param list<array{name:string,file_type:string}> $files    Files to attach.
	 * @param list<array<array-key,mixed>>              $versions Versions of the item.
	 * @param list<int>                                 $unlinked Those without a link.
	 * @return array<int,array<array-key,mixed>> Version by the index of its file.
	 */
	private static function places( array $files, array $versions, array $unlinked ): array {
		$free   = array_filter(
			$versions,
			static function ( array $version ) use ( $unlinked ): bool {
				return 'main' === $version['version_role'] && in_array( $version['readiness_status'], array( 'ready', Free_Library_Recording_Parts::PART ), true ) && in_array( (int) $version['id'], $unlinked, true );
			}
		);
		$places = array();
		foreach ( array( true, false ) as $by_name ) {
			foreach ( $files as $index => $file ) {
				foreach ( $free as $key => $version ) {
					if ( ! isset( $places[ $index ] ) && 0 === strcasecmp( $file['file_type'], (string) $version['file_type'] ) && ( $file['name'] === $version['original_filename'] || ( ! $by_name && 'ready' === $version['readiness_status'] ) ) ) {
						$places[ $index ] = $version;
						unset( $free[ $key ] );
					}
				}
			}
		}
		return $places;
	}

	/**
	 * Return a work to the list with a reason, in a transaction of its own.
	 *
	 * @param int                                 $reservation_id Reservation.
	 * @param string                              $reason         Why it could not be made.
	 * @param array<int,array<string,mixed>>|null $matches  What the catalogue has of it now.
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function give_back( int $reservation_id, string $reason, ?array $matches = null ): array {
		return $this->settle(
			$reservation_id,
			'reserved',
			function ( array $work ) use ( $reason, $matches ): bool {
				$store   = $this->ports['store'];
				$payload = null === $matches ? null : array_merge( $work['proposal']['payload'], array( 'matches' => $matches ) );
				// The reason holds for the proposal as it is written here.
				return $store->save_proposal( $work['proposal']['id'], 'open', $payload, null === $matches ? null : 'known_work' )
					&& $store->save_reservation( $work['id'], 'returned', 0, array( 'reason' => $reason ) )
					&& ( 'files_changed' !== $reason || $store->regroup( $work['proposal']['id'] ) );
			}
		);
	}

	/**
	 * Take one work back: delete an untouched draft, or remove the versions it added.
	 *
	 * Each step can be repeated: what is already gone is passed over.
	 *
	 * @param array<string,mixed> $work Work.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function withdraw( array $work ): array {
		// Saving an item takes the same lock, so nobody works on it between the look and the deletion.
		$release = $work['item_id'] > 0 ? call_user_func( $this->ports['lock_item'], $work['item_id'] ) : null;
		if ( null === $release && $work['item_id'] > 0 ) {
			return self::retry( 'item_busy' );
		}
		try {
			return $this->remove( $work );
		} finally {
			if ( null !== $release ) {
				$release();
			}
		}
	}

	/**
	 * Remove what one work added, under the lock of its item.
	 *
	 * @param array<string,mixed> $work Work.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function remove( array $work ): array {
		$store    = $this->ports['store'];
		$progress = $work['progress'];
		$item_id  = $work['item_id'];
		$item     = $item_id > 0 ? $store->item( $item_id ) : null;
		if ( false === $item ) {
			return self::retry( 'read_failed' );
		}
		if ( null === $item ) {
			return $this->reopen( $work['id'], $item_id );
		}
		$versions = $store->versions( $item_id );
		if ( null === $versions ) {
			return self::retry( 'read_failed' );
		}
		$present = array_map( 'intval', array_column( $versions, 'id' ) );
		$added   = array_map( 'intval', $progress['version_ids'] ?? array() );
		$owner   = $this->owner( $work );
		$writer  = $owner > 0 ? $owner : (int) $work['actor'];
		$may     = true === call_user_func( $this->ports['may_edit'], $writer, $item_id );

		// A file that was copied into the Library may be the only one left: its draft is as good as edited.
		$copied = $this->ports['links']->any_copied( isset( $progress['target_item_id'] ) ? array_merge( $added, array_map( 'intval', array_column( $progress['taken'] ?? array(), 'id' ) ) ) : $present );
		if ( null === $copied ) {
			return self::retry( 'read_failed' );
		}
		if ( $copied ) {
			return $this->leave( $work['id'], 'touched' );
		}

		if ( isset( $progress['target_item_id'] ) ) {
			$mine = array_values( array_intersect( $added, $present ) );
			// A version that was taken over is given back only while it still reads what this work gave it.
			$values = array_column( $versions, 'source_value', 'id' );
			$taken  = array_values(
				array_filter(
					$progress['taken'] ?? array(),
					static function ( array $old ) use ( $values ): bool {
						return ( $values[ $old['id'] ] ?? null ) === $old['link'];
					}
				)
			);
			if ( array() === $mine && array() === $taken ) {
				return $this->reopen( $work['id'] );
			}
			if ( ! $may ) {
				return $this->leave( $work['id'], 'touched' );
			}
			// A recording goes with all of its files, and some of them may have come with another work.
			$going = Free_Library_Recording_Parts::with_parts( $mine );
			if ( null === $going ) {
				return self::retry( 'read_failed' );
			}
			if ( array_diff( array_intersect( $going, $present ), $mine ) ) {
				return $this->leave( $work['id'], 'touched' );
			}
			if ( $mine ) {
				$removed = $this->ports['media']->delete_versions( $mine, $item_id );
				if ( true !== $removed ) {
					return $this->not_removed( $work['id'], $removed );
				}
				free_library_bump_public_cache_version();
			}
			$outcome = $this->reopen( $work['id'], 0, $taken );
			if ( $taken && 'done' === $outcome['state'] ) {
				free_library_bump_public_cache_version();
			}
			return $outcome;
		}

		$children = $store->children( $item_id );
		if ( null === $children ) {
			return self::retry( 'read_failed' );
		}
		if ( ! $may || ! self::untouched( $item, $progress, $present, $children ) ) {
			return $this->leave( $work['id'], 'touched' );
		}
		$deleted = $this->ports['writer']->delete_item( $item_id );
		// The item can be gone although what follows a deletion failed.
		if ( true !== $deleted && ! ( is_wp_error( $deleted ) && ! empty( $deleted->get_error_data()['catalogue_deleted'] ) ) ) {
			return $this->not_removed( $work['id'], $deleted );
		}
		if ( 'done' === ( $progress['cover'] ?? null ) ) {
			call_user_func( $this->ports['discard'], self::cover_paths( $item_id, $item ) );
		}
		return $this->reopen( $work['id'], $item_id );
	}

	/**
	 * Whether nobody has touched a draft the job made, so that taking it back may delete it.
	 *
	 * Another work's files, or a part put under it, would be lost with the draft.
	 *
	 * @param array<array-key,mixed> $item     Item.
	 * @param array<string,mixed>    $progress What the job recorded.
	 * @param int[]                  $present  Versions the item has.
	 * @param int                    $children Items that name it as their parent.
	 */
	public static function untouched( array $item, array $progress, array $present, int $children ): bool {
		return 'draft' === $item['status'] && self::unchanged( $item, $progress ) && 0 === $children && ! array_diff( $present, array_map( 'intval', $progress['version_ids'] ?? array() ) );
	}

	/**
	 * The files of the cover this job gave an item: the image and what was derived from it.
	 *
	 * Only files in the item's own folder are named, so none that another item shows.
	 *
	 * @param int                    $item_id Item.
	 * @param array<array-key,mixed> $item    Item as it was before it was deleted.
	 * @return list<string>
	 */
	private static function cover_paths( int $item_id, array $item ): array {
		$extra = json_decode( (string) $item['extra_data'], true );
		$paths = array( $item['thumbnail_path'], $item['og_image_path'], $extra['cover_derivatives']['source_path'] ?? null );
		return array_values(
			array_unique(
				array_filter(
					$paths,
					static function ( $path ) use ( $item_id ): bool {
						return is_string( $path ) && 1 === preg_match( '#^free-library/items/[^/0-9]*' . $item_id . '_[^/]+/[^/]+$#', $path );
					}
				)
			)
		);
	}

	/**
	 * Judge a deletion that did not happen.
	 *
	 * @param int   $reservation_id Reservation.
	 * @param mixed $result         What the deletion answered.
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function not_removed( int $reservation_id, $result ): array {
		$status = is_wp_error( $result ) ? self::status( $result ) : 0;
		return $status >= 400 && $status < 500 && ! in_array( $status, self::PASSING_STATUSES, true ) ? $this->leave( $reservation_id, 'touched' ) : self::retry( 'delete_failed' );
	}

	/**
	 * Open a taken-back proposal again.
	 *
	 * @param int                        $reservation_id Reservation.
	 * @param int                        $gone           Item that is deleted, or zero when it stays.
	 * @param list<array<string,mixed>>  $taken          Taken-over versions that lose their link again and stay.
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function reopen( int $reservation_id, int $gone = 0, array $taken = array() ): array {
		return $this->settle(
			$reservation_id,
			'withdrawing',
			function ( array $work ) use ( $gone, $taken ): bool {
				$store = $this->ports['store'];
				if ( $taken && ! $this->ports['links']->remove_for_versions( array_column( $taken, 'id' ) ) ) {
					return false;
				}
				foreach ( $taken as $old ) {
					if ( ! $store->set_version_file( (int) $old['id'], $old['value'], $old['hash'], $old['name'] ) ) {
						return false;
					}
				}
				return $store->save_reservation( $work['id'], 'returned', 0, array() )
					&& $store->save_proposal( $work['proposal']['id'], 'open' )
					&& $store->regroup( $work['proposal']['id'] )
					&& ( 0 === $gone || $store->forget_match( $gone ) );
			}
		);
	}

	/**
	 * Leave a work applied, saying why it was not taken back.
	 *
	 * @param int    $reservation_id Reservation.
	 * @param string $reason         touched or actor.
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function leave( int $reservation_id, string $reason ): array {
		return $this->settle(
			$reservation_id,
			'withdrawing',
			function ( array $work ) use ( $reason ): bool {
				$progress = array_merge( $work['progress'], array( 'reason' => $reason ) );
				unset( $progress['attempts'] );
				return $this->ports['store']->save_reservation( $work['id'], 'applied', $work['item_id'], $progress )
					// The list shows the row anew.
					&& $this->ports['store']->save_proposal( $work['proposal']['id'], 'applied' );
			}
		);
	}

	/**
	 * Give a new draft its cover, when the work has one. A cover that fails is left out.
	 *
	 * @param array<string,mixed> $work Work.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function cover( array $work ): array {
		$item_id = $work['item_id'];
		$item    = $this->ports['store']->item( $item_id );
		if ( false === $item ) {
			return self::retry( 'read_failed' );
		}
		// After a run that died, this may be long after the draft was made.
		$owner = $this->owner( $work );
		$writer = $owner > 0 ? $owner : (int) $work['actor'];
		if ( null === $item || true !== call_user_func( $this->ports['may_edit'], $writer, $item_id ) ) {
			return $this->covered( $work, 'none', null );
		}
		$versions = $this->ports['store']->versions( $item_id );
		if ( null === $versions ) {
			return self::retry( 'read_failed' );
		}
		$main = null;
		foreach ( $versions as $version ) {
			if ( in_array( (int) $version['id'], $work['progress']['version_ids'] ?? array(), true ) && ( null === $main || ! empty( $version['is_primary'] ) ) ) {
				$main = $version;
			}
		}
		if ( null === $main ) {
			return $this->covered( $work, 'none', null );
		}
		$fingerprint = Free_Library_Item_PDF_Cover_Service::version_source_fingerprint( $item_id, (int) $main['id'], $main );
		$extra       = json_decode( (string) $item['extra_data'], true );
		$extra       = is_array( $extra ) ? $extra : array();
		$revision    = (int) $item['content_revision'];
		if ( ! empty( $item['thumbnail_path'] ) || ! empty( $item['og_image_path'] ) ) {
			// A run that died after attaching it left the mark of this file.
			$ours = ( $extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['fingerprint'] ?? null ) === $fingerprint && self::left_at( $item, (int) $work['progress']['content_revision'] + 1 );
			return $this->covered( $work, $ours ? 'done' : 'none', $ours ? $item : null );
		}
		$unchanged = self::unchanged( $item, $work['progress'] );
		try {
			$cover = $this->ports['covers']->read(
				array(
					'payload'   => $work['proposal']['payload'],
					'source_id' => $work['proposal']['source_uuid'],
				)
			);
			$path  = 'ok' === $cover['state'] ? call_user_func( $this->ports['preview'], $cover['bytes'] ) : null;
			if ( null === $path ) {
				return $this->covered( $work, 'none', null );
			}
			$extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ] = array( 'fingerprint' => $fingerprint );
			$written = $this->ports['writer']->update_item(
				$item_id,
				array(
					'thumbnail_path'    => $path,
					'extra_data'        => $extra,
					'expected_revision' => $revision,
				),
				array(
					'operation'          => 'item_pdf_cover',
					'source_fingerprint' => $fingerprint,
					'version_id'         => (int) $main['id'],
				)
			);
		} catch ( Throwable $exception ) {
			return $this->covered( $work, 'none', null );
		}
		if ( is_wp_error( $written ) ) {
			return $this->covered( $work, 'none', null );
		}
		$after = $this->ports['store']->item( $item_id );
		// A later revision is somebody else's, and not for the job to vouch for.
		return $this->covered( $work, 'done', $unchanged && is_array( $after ) && $revision + 1 === (int) $after['content_revision'] ? $after : null );
	}

	/**
	 * Record what became of a cover, and the item as the job left it.
	 *
	 * @param array<string,mixed>         $work  Work.
	 * @param string                      $cover done or none.
	 * @param array<array-key,mixed>|null $item  Item whose revision the job may vouch for, or null.
	 * @phpstan-param Work $work
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function covered( array $work, string $cover, ?array $item ): array {
		// A take-back asked for meanwhile still needs the revision.
		return $this->settle(
			$work['id'],
			null,
			function ( array $locked ) use ( $cover, $item ): bool {
				$progress = array_merge( $locked['progress'], array( 'cover' => $cover ) );
				if ( null !== $item ) {
					$progress['content_revision'] = (int) $item['content_revision'];
				}
				return $this->ports['store']->save_reservation( $locked['id'], $locked['state'], $locked['item_id'], $progress );
			}
		);
	}

	/**
	 * Change one reservation in a transaction of its own, unless it has moved on.
	 *
	 * @param int         $reservation_id Reservation.
	 * @param string|null $state          State it must still have, or null for any.
	 * @param callable    $write          Writes on the locked work; false when a write failed.
	 * @return array{state:'done'|'skipped'|'retry',reason:string}
	 */
	private function settle( int $reservation_id, ?string $state, callable $write ): array {
		$store = $this->ports['store'];
		if ( ! $store->begin() ) {
			return self::retry( 'transaction_failed' );
		}
		$done = false;
		try {
			$work = $store->read( $reservation_id );
			if ( false === $work ) {
				return self::retry( 'read_failed' );
			}
			if ( null === $work || ( null !== $state && $state !== $work['state'] ) ) {
				return self::outcome( 'skipped' );
			}
			$done = true === $write( $work ) && $store->finish();
			return $done ? self::outcome( 'done' ) : self::retry( 'state_write_failed' );
		} finally {
			if ( ! $done ) {
				$store->cancel();
			}
		}
	}

	/**
	 * Whether an item is still as the job left it.
	 *
	 * @param array<array-key,mixed> $item     Item.
	 * @param array<string,mixed>    $progress What the job recorded.
	 */
	private static function unchanged( array $item, array $progress ): bool {
		return self::left_at( $item, (int) ( $progress['content_revision'] ?? 0 ) );
	}

	/**
	 * Whether nobody has saved an item since a revision.
	 *
	 * The sizes of a cover are made later, in the background. That write makes a revision too, and names it.
	 *
	 * @param array<array-key,mixed> $item     Item.
	 * @param int                    $revision Revision.
	 */
	private static function left_at( array $item, int $revision ): bool {
		$now = (int) $item['content_revision'];
		if ( $now === $revision ) {
			return true;
		}
		$extra = json_decode( (string) $item['extra_data'], true );
		return $now === $revision + 1 && $now === ( $extra['cover_derivatives']['item_revision'] ?? null );
	}

	/**
	 * A rolled-back save may have left a new cache version in the object cache only.
	 */
	private function forget_cache_version(): void {
		wp_cache_delete( 'free_library_public_cache_version', 'options' );
		free_library_bump_public_cache_version();
	}

	/**
	 * The HTTP status of an error.
	 *
	 * @param WP_Error $error Error.
	 */
	private static function status( WP_Error $error ): int {
		$data = $error->get_error_data();
		return is_array( $data ) ? (int) ( $data['status'] ?? 500 ) : 500;
	}

	/**
	 * An outcome without a failure.
	 *
	 * @param 'done'|'skipped' $state State.
	 * @return array{state:'done'|'skipped',reason:string}
	 */
	private static function outcome( string $state ): array {
		return array(
			'state'  => $state,
			'reason' => 'accepted',
		);
	}

	/**
	 * A passing failure.
	 *
	 * @param string $reason Reason token.
	 * @return array{state:'retry',reason:string}
	 */
	private static function retry( string $reason ): array {
		return array(
			'state'  => 'retry',
			'reason' => $reason,
		);
	}
}

<?php
/**
 * Merging the records of one person, and trying the merge first.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
require_once __DIR__ . '/trait-free-library-author-writes.php';

foreach ( array(
	'Free_Library_TOC_Author_Reference_Guard' => '/../core/class-free-library-toc-author-reference-guard.php',
	'Free_Library_Author_Identifiers'         => '/../core/class-free-library-author-identifiers.php',
	'Free_Library_Author_Addresses'           => '/../core/class-free-library-author-addresses.php',
	'Free_Library_Stored_Text'                => '/../core/class-free-library-stored-text.php',
) as $free_library_class => $free_library_file ) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * One merge, or one trial of it. The trial reads under the same locks, decides
 * with the same code and then rolls back, so that it cannot promise something
 * else than the merge does.
 */
final class Free_Library_Author_Merge {
	use Free_Library_Author_Writes;

	const ROWS = 50;
	const TEXT = 200;

	/**
	 * Identifiers of which two different values mean two people.
	 */
	const DISTINGUISHING = array( 'wikidata', 'isni', 'orcid' );

	/**
	 * A refusal that has its own code, to answer with once rolled back.
	 *
	 * @var WP_Error|null
	 */
	private $refusal = null;

	/**
	 * Versions whose lists went into the last fingerprint.
	 *
	 * @var list<int>
	 */
	private array $fingerprinted = array();

	/**
	 * Run the merge or its trial. The caller has checked the form of the arguments.
	 *
	 * @param int         $primary_id      Person who remains.
	 * @param list<int>   $merge_ids       People merged into them, in this order.
	 * @param bool        $make_pseudonyms Whether their names are kept.
	 * @param bool        $dry_run         Only say what would happen.
	 * @param string|null $expected_state  Fingerprint a trial gave, to refuse a changed merge.
	 * @return WP_REST_Response|WP_Error
	 * @throws RuntimeException When a pre-transaction dependency or failure reporter raises a runtime failure.
	 */
	public function run( int $primary_id, array $merge_ids, bool $make_pseudonyms, bool $dry_run = false, ?string $expected_state = null ) {
		if ( ! free_library_is_editor_or_admin() ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to merge authors.', 'free-library' ), array( 'status' => 403 ) );
		}
		$this->author_contention = false;
		$this->refusal           = null;
		$this->fingerprinted     = array();

		$wpdb          = $GLOBALS['wpdb'] ?? null;
		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );
		$rel_table     = $db_manager->get_table_name( 'item_author_relationships' );
		$aliases_table = $db_manager->get_table_name( 'author_aliases' );

		if ( ! $this->begin_author_transaction( $wpdb ) ) {
			return new WP_Error( 'author_merge_failed', __( 'The author merge transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
		}

		$transaction_open = true;
		try {
			$authors_by_id  = $this->lock_people( $wpdb, $authors_table, $primary_id, $merge_ids );
			$primary_author = $authors_by_id[ $primary_id ];
			$account        = $this->account_to_adopt( $authors_by_id, $primary_id, $merge_ids );

			$elsewhere = array();
			$state     = '';
			if ( $dry_run || null !== $expected_state ) {
				$elsewhere = apply_filters( 'free_library_author_merge_preview', array(), $primary_id, $merge_ids );
				if ( ! $this->author_transaction_is_current( $wpdb ) ) {
					throw new RuntimeException( 'external_reference_failed' );
				}
				$state = $this->state( $wpdb, $authors_by_id, $primary_id, $merge_ids, $make_pseudonyms, $elsewhere );
			}

			if ( $dry_run ) {
				$preview = $this->preview( $wpdb, $authors_by_id, $primary_id, $merge_ids, $make_pseudonyms, $account, $state, $elsewhere );
				if ( ! $this->rollback_author_transaction( $wpdb ) ) {
					throw new RuntimeException( 'author_merge_failed' );
				}
				$transaction_open = false;
				return new WP_REST_Response( $preview, 200 );
			}

			if ( null === $account ) {
				throw new RuntimeException( 'author_merge_network_identity_conflict' );
			}
			if ( null !== $expected_state && ! hash_equals( $state, $expected_state ) ) {
				$this->refusal = $this->changed();
				throw new RuntimeException( 'author_merge_changed' );
			}

			$this->take_over_record( $wpdb, $authors_table, $primary_author, $this->inherited( $authors_by_id, $primary_id, $merge_ids )['set'], $account );

			// The guard also reads every list itself, so a list the index misses is
			// still found. What it finds is rewritten, and then it must find nothing.
			$rewritten = array();
			if ( $this->lists_name_people( $wpdb, $merge_ids ) ) {
				$rewritten = $this->rewrite_lists( $wpdb, array_fill_keys( $merge_ids, $primary_id ) );
				if ( null !== $expected_state && array_diff( $rewritten, $this->fingerprinted ) ) {
					$this->refusal = $this->changed();
					throw new RuntimeException( 'author_merge_changed' );
				}
				if ( $this->lists_name_people( $wpdb, $merge_ids ) ) {
					throw new RuntimeException( 'author_merge_toc_references' );
				}
			}

			$external_preview = apply_filters( 'free_library_author_merge_preview', array(), $primary_id, $merge_ids );
			if ( ! $this->author_transaction_is_current( $wpdb ) ) {
				throw new RuntimeException( 'external_reference_failed' );
			}
			$external_result = apply_filters(
				'free_library_author_merge_references',
				true,
				$primary_id,
				$merge_ids,
				$make_pseudonyms
			);
			$this->note_author_contention( $wpdb );
			if ( ! $this->author_transaction_is_current( $wpdb ) || is_wp_error( $external_result ) || false === $external_result ) {
				throw new RuntimeException( 'external_reference_failed' );
			}

			// Before the rows go: their slugs are read from them.
			$identifiers = Free_Library_Author_Identifiers::take_over( $primary_id, $merge_ids );
			$this->note_author_contention( $wpdb );
			if ( is_wp_error( $identifiers ) || ! $this->author_transaction_is_current( $wpdb ) ) {
				throw new RuntimeException( 'author_identifier_update_failed' );
			}
			$addresses = Free_Library_Author_Addresses::take_over( $primary_id, $merge_ids );
			$this->note_author_contention( $wpdb );
			if ( true !== $addresses || ! $this->author_transaction_is_current( $wpdb ) ) {
				throw new RuntimeException( 'author_address_update_failed' );
			}

			$lookups_table = (string) Free_Library_Database::instance()->get_table_name( 'author_lookups' );
			foreach ( $merge_ids as $source_id ) {
				$this->move_person( $wpdb, $rel_table, $aliases_table, $authors_table, $primary_id, $authors_by_id[ $source_id ], $make_pseudonyms );
				if ( false === $wpdb->delete( $lookups_table, array( 'author_id' => $source_id ), array( '%d' ) ) ) {
					throw new RuntimeException( 'author_lookup_cleanup_failed' );
				}
			}

			$synced = $this->sync_item_author_strings( $wpdb, $primary_id );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) || is_wp_error( $synced ) ) {
				throw new RuntimeException( 'author_string_sync_failed' );
			}
			if ( ! $this->commit_author_transaction( $wpdb ) ) {
				throw new RuntimeException( 'author_merge_commit_failed' );
			}
			$transaction_open = false;
			$this->refresh_contents_index( $rewritten );
			if ( ! $this->complete_author_cache( $wpdb ) ) {
				throw new RuntimeException( 'author_merge_completion_failed' );
			}
			do_action( 'free_library_authors_merged', $primary_id, array_map( 'intval', $merge_ids ) );
			if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
				throw new RuntimeException( 'author_merge_commit_failed' );
			}

			return new WP_REST_Response(
				array(
					'message'             => __( 'Authors merged successfully.', 'free-library' ),
					'primary_author'      => (object) Free_Library_Author_Response_Projection::record( (array) $primary_author ),
					'external_references' => $external_preview,
				),
				200
			);

		} catch ( Throwable $e ) {
			if ( ! $transaction_open ) {
				return new WP_Error(
					'author_merge_completion_incomplete',
					__( 'The authors were merged, but final processing could not be confirmed.', 'free-library' ),
					array(
						'status'            => 500,
						'authors_merged'    => true,
						'primary_author_id' => $primary_id,
						'merged_author_ids' => $merge_ids,
					)
				);
			}
			return $this->abort( $wpdb, $this->failure( $e->getMessage() ) );
		}
	}

	/** The answer when something is no longer as it was in the trial. */
	private function changed(): WP_Error {
		return new WP_Error( 'author_merge_changed', __( 'Something about these people has changed since you looked. Look again before merging.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * The answer for a merge that stopped before it was committed.
	 *
	 * @param string $reason Internal reason.
	 */
	private function failure( string $reason ): WP_Error {
		if ( $this->author_contention ) {
			return new WP_Error( 'author_merge_busy', __( 'The records are being changed by somebody else. Nothing was merged; try again.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( null !== $this->refusal ) {
			return $this->refusal;
		}
		if ( 'author_merge_network_identity_conflict' === $reason ) {
			return new WP_Error( 'author_merge_network_identity_conflict', __( 'This merge combines Network-linked authors with conflicting user mappings. Resolve the linked accounts first.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( 'author_merge_toc_references' === $reason ) {
			return new WP_Error( 'author_merge_toc_references', __( 'This merge includes an author referenced by a draft or published table of contents. Complete the TOC-aware merge first.', 'free-library' ), array( 'status' => 409 ) );
		}
		$status = array(
			'primary_author_not_found' => 404,
			'author_set_changed'       => 409,
		)[ $reason ] ?? 500;
		return new WP_Error( 'author_merge_failed', __( 'The authors could not be merged safely.', 'free-library' ), array( 'status' => $status ) );
	}

	/**
	 * Refuse to report a normal conflict when rollback itself could not be proved.
	 *
	 * @param mixed    $owner Captured original connection.
	 * @param WP_Error $error Error of the operation that failed.
	 */
	private function abort( $owner, WP_Error $error ): WP_Error {
		return $this->rollback_author_transaction( $owner )
			? $error
			: new WP_Error( 'author_merge_failed', __( 'The authors could not be merged safely.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Lock every person of the merge, always in the order of their numbers.
	 *
	 * @param mixed     $wpdb       Captured connection.
	 * @param string    $table      Authors table.
	 * @param int       $primary_id Person who remains.
	 * @param list<int> $merge_ids  People merged.
	 * @return array<int,stdClass> Rows by number.
	 * @throws RuntimeException When the people are not all there.
	 */
	private function lock_people( $wpdb, string $table, int $primary_id, array $merge_ids ): array {
		$all_ids = array_merge( array( $primary_id ), $merge_ids );
		$sql     = $this->author_sync_db( $wpdb, 'prepare', array_merge( array( $table ), $all_ids ), 'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $all_ids ), '%d' ) ) . ') ORDER BY id ASC FOR UPDATE' );
		$rows    = is_string( $sql ) ? $this->author_sync_db( $wpdb, 'rows', array( $sql ) ) : false;
		if ( ! is_array( $rows ) ) {
			throw new RuntimeException( 'author_lookup_failed' );
		}
		$by_id = array();
		foreach ( $rows as $row ) {
			$id = $this->author_list_nonnegative_total( get_object_vars( $row )['id'] ?? null );
			if ( null === $id || $id < 1 || ! in_array( $id, $all_ids, true ) || isset( $by_id[ $id ] ) ) {
				throw new RuntimeException( 'author_lookup_failed' );
			}
			$by_id[ $id ] = $row;
		}
		// Somebody named only by works that another account keeps private is not there for this one (ADR-0226).
		$untold = Free_Library_Policy_Service::untold_authors( $all_ids, 0 );
		if ( null === $untold ) {
			throw new RuntimeException( 'author_lookup_failed' );
		}
		$by_id = array_diff_key( $by_id, array_flip( $untold ) );
		if ( ! isset( $by_id[ $primary_id ] ) ) {
			throw new RuntimeException( 'primary_author_not_found' );
		}
		if ( count( $by_id ) !== count( $all_ids ) ) {
			throw new RuntimeException( 'author_set_changed' );
		}
		return $by_id;
	}

	/**
	 * The account the remaining person takes over.
	 *
	 * @param array<int,stdClass> $people     Locked rows.
	 * @param int                 $primary_id Person who remains.
	 * @param list<int>           $merge_ids  People merged.
	 * @return int|null The account, 0 for none to take over, null when the accounts differ.
	 */
	private function account_to_adopt( array $people, int $primary_id, array $merge_ids ): ?int {
		$primary = (int) ( $people[ $primary_id ]->network_user_id ?? 0 );
		$others  = array();
		foreach ( $merge_ids as $source_id ) {
			$account = (int) ( $people[ $source_id ]->network_user_id ?? 0 );
			if ( $account > 0 && $account !== $primary ) {
				$others[ $account ] = true;
			}
		}
		if ( ! $others ) {
			return 0;
		}
		return 0 === $primary && 1 === count( $others ) ? (int) array_key_first( $others ) : null;
	}

	/**
	 * What the remaining record lacks and takes from the others, in their order,
	 * and what cannot be kept.
	 *
	 * @param array<int,stdClass> $people     Locked rows.
	 * @param int                 $primary_id Person who remains.
	 * @param list<int>           $merge_ids  People merged.
	 * @return array{set:array<string,mixed>,taken:list<array{what:string,from:int,value:string}>,lost:list<array{what:string,from:int,value:string}>}
	 */
	private function inherited( array $people, int $primary_id, array $merge_ids ): array {
		// What is named => the column that says whether it is there, and those that go with it.
		$fields = array(
			'bio'   => array( 'bio', array( 'override_bio' ) ),
			'photo' => array( 'photo_path', array( 'og_photo_path', 'override_photo' ) ),
			'born'  => array( 'date_of_birth', array() ),
			'died'  => array( 'date_of_death', array() ),
			'note'  => array( 'certainty_note', array() ),
		);
		$result = array(
			'set'   => array(),
			'taken' => array(),
			'lost'  => array(),
		);
		foreach ( $fields as $what => list( $column, $with ) ) {
			$held = $this->comparable( $what, $people[ $primary_id ]->{$column} ?? '' );
			foreach ( $merge_ids as $source_id ) {
				$stored = $people[ $source_id ]->{$column} ?? '';
				$value  = $this->comparable( $what, $stored );
				if ( '' === $value ) {
					continue;
				}
				// A photograph is told by its file, which says nothing to a reader.
				$shown = 'photo' === $what ? '' : mb_substr( $value, 0, self::TEXT, 'UTF-8' );
				if ( '' === $held ) {
					$held                     = $value;
					$result['set'][ $column ] = $stored;
					foreach ( $with as $other ) {
						if ( isset( $people[ $source_id ]->{$other} ) ) {
							$result['set'][ $other ] = $people[ $source_id ]->{$other};
						}
					}
					$result['taken'][] = array(
						'what'  => $what,
						'from'  => $source_id,
						'value' => $shown,
					);
				} elseif ( $held !== $value ) {
					$result['lost'][] = array(
						'what'  => $what,
						'from'  => $source_id,
						'value' => $shown,
					);
				}
			}
		}
		return $this->with_borrowed( $people, $primary_id, $result );
	}

	/**
	 * Keep borrowed credits with the photograph or text they belong to.
	 *
	 * @param array<int,stdClass> $people     Locked rows.
	 * @param int                 $primary_id Person who remains.
	 * @param array<string,mixed> $result     Inherited fields so far.
	 * @return array<string,mixed>
	 */
	private function with_borrowed( array $people, int $primary_id, array $result ): array {
		$decode = static function ( $raw ): array {
			$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
			return is_array( $data ) ? $data : array();
		};
		$borrowed = $decode( $people[ $primary_id ]->borrowed ?? null );
		$changed  = false;
		foreach ( array( 'photo', 'bio' ) as $what ) {
			foreach ( $result['taken'] as $taken ) {
				if ( $taken['what'] !== $what || ! isset( $people[ $taken['from'] ] ) ) {
					continue;
				}
				$source = $decode( $people[ $taken['from'] ]->borrowed ?? null );
				if ( isset( $source[ $what ] ) ) {
					$borrowed[ $what ] = $source[ $what ];
					if ( isset( $source['wikidata'] ) && ! isset( $borrowed['wikidata'] ) ) {
						$borrowed['wikidata'] = $source['wikidata'];
					}
					$changed = true;
				} elseif ( isset( $borrowed[ $what ] ) ) {
					// It belonged to what stood here before.
					unset( $borrowed[ $what ] );
					$changed = true;
				}
			}
		}
		if ( $changed ) {
			$result['set']['borrowed'] = wp_json_encode( $borrowed );
		}
		return $result;
	}

	/**
	 * A stored field as a reader would compare it; empty when there is nothing.
	 *
	 * @param string $what   Field.
	 * @param mixed  $stored Stored value.
	 */
	private function comparable( string $what, $stored ): string {
		$text = (string) $stored;
		if ( 'bio' === $what && '' !== $text ) {
			// A picture alone is a biography somebody made; empty paragraphs are not.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Keeps the pictures, which wp_strip_all_tags() cannot.
			$text = html_entity_decode( strip_tags( Free_Library_Stored_Text::read( $text ), '<img>' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text = (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text );
		}
		return trim( $text );
	}

	/**
	 * Write what the remaining record takes over onto its row.
	 *
	 * @param mixed               $wpdb    Captured connection.
	 * @param string              $table   Authors table.
	 * @param stdClass            $primary Locked row, kept up to date for the answer.
	 * @param array<string,mixed> $values  Fields taken over.
	 * @param int                 $account Account to adopt, or 0.
	 * @throws RuntimeException When the row could not be written.
	 */
	private function take_over_record( $wpdb, string $table, stdClass $primary, array $values, int $account ): void {
		if ( $values ) {
			$values['date_modified'] = current_time( 'mysql' );
		}
		if ( $account > 0 ) {
			$values['network_user_id'] = $account;
			$values['author_type']     = 'network';
		}
		if ( ! $values ) {
			return;
		}
		$updated = $wpdb->update( $table, $values, array( 'id' => (int) $primary->id ) );
		$this->note_author_contention( $wpdb );
		if ( ! is_int( $updated ) || $updated < 0 || ! $this->author_profile_driver_is_current( $wpdb ) ) {
			throw new RuntimeException( 'author_merge_network_update_failed' );
		}
		foreach ( $values as $column => $value ) {
			$primary->{$column} = $value;
		}
	}

	/**
	 * Whether any contents list still names one of these people.
	 *
	 * @param mixed     $wpdb      Captured connection.
	 * @param list<int> $merge_ids People merged.
	 * @throws RuntimeException When that could not be checked.
	 * @phpstan-impure
	 */
	private function lists_name_people( $wpdb, array $merge_ids ): bool {
		if ( ! $this->author_profile_driver_is_current( $wpdb ) ) {
			throw new RuntimeException( 'author_lookup_failed' );
		}
		$references = ( new Free_Library_TOC_Author_Reference_Guard() )->has_references( $merge_ids );
		$this->note_author_contention( $wpdb );
		if ( ! $this->author_transaction_is_current( $wpdb ) || is_wp_error( $references ) ) {
			throw new RuntimeException( 'toc_reference_probe_failed' );
		}
		return $references;
	}

	/**
	 * Point the contents lists that name the merged people at the remaining one.
	 *
	 * @param mixed          $wpdb         Captured connection.
	 * @param array<int,int> $replacements Old => new.
	 * @return list<int> Versions rewritten.
	 * @throws RuntimeException When a list cannot be rewritten.
	 */
	private function rewrite_lists( $wpdb, array $replacements ): array {
		// Only a list the index names is rewritten.
		if ( ! $this->listing_versions( $wpdb, array_keys( $replacements ) ) ) {
			return array();
		}
		$versions = ( new Free_Library_Version_TOC_Service() )->replace_authors( $replacements );
		$this->note_author_contention( $wpdb );
		if ( is_wp_error( $versions ) ) {
			if ( 'author_merge_busy' === $versions->get_error_code() ) {
				$this->author_contention = true;
			} elseif ( 'author_merge_toc_unreadable' === $versions->get_error_code() ) {
				$this->refusal = $this->with_item( $wpdb, $versions );
			}
			throw new RuntimeException( 'author_merge_toc_failed' );
		}
		if ( ! $this->author_transaction_is_current( $wpdb ) ) {
			throw new RuntimeException( 'author_merge_toc_failed' );
		}
		return $versions;
	}

	/**
	 * Move one person's credits and names to the remaining one and delete the record.
	 *
	 * @param mixed    $wpdb            Captured connection.
	 * @param string   $rel_table       Credits of items.
	 * @param string   $aliases_table   Other names.
	 * @param string   $authors_table   People.
	 * @param int      $primary_id      Person who remains.
	 * @param stdClass $author          Locked row of the person merged.
	 * @param bool     $make_pseudonyms Whether the name is kept.
	 * @throws RuntimeException When a step cannot be confirmed.
	 */
	private function move_person( $wpdb, string $rel_table, string $aliases_table, string $authors_table, int $primary_id, stdClass $author, bool $make_pseudonyms ): void {
		if ( $make_pseudonyms ) {
			$sql = $this->author_sync_db( $wpdb, 'prepare', array( $rel_table, $primary_id, $author->name, $author->id ), "UPDATE IGNORE %i SET author_id = %d, display_name = COALESCE(NULLIF(display_name, ''), %s) WHERE author_id = %d" );
		} else {
			// A printed credit that only repeats the source author's name
			// moves with the merge; a deliberate different credit stays.
			$sql = $this->author_sync_db( $wpdb, 'prepare', array( $rel_table, $primary_id, $author->name, $author->id ), "UPDATE IGNORE %i SET author_id = %d, display_name = NULLIF(NULLIF(display_name, ''), %s) WHERE author_id = %d" );
		}
		$relationships_updated = is_string( $sql ) ? $this->author_sync_db( $wpdb, 'write', array( $sql ) ) : false;
		if ( false === $relationships_updated || ! $this->author_profile_driver_is_current( $wpdb ) ) {
			throw new RuntimeException( 'author_relationship_update_failed' );
		}

		$deleted = $wpdb->delete( $rel_table, array( 'author_id' => $author->id ), array( '%d' ) );
		$this->note_author_contention( $wpdb );
		if ( ! is_int( $deleted ) || $deleted < 0 || ! $this->author_profile_driver_is_current( $wpdb ) ) {
			throw new RuntimeException( 'author_relationship_cleanup_failed' );
		}
		$updated = $wpdb->update( $aliases_table, array( 'author_id' => $primary_id ), array( 'author_id' => $author->id ), array( '%d' ), array( '%d' ) );
		$this->note_author_contention( $wpdb );
		if ( ! is_int( $updated ) || $updated < 0 || ! $this->author_profile_driver_is_current( $wpdb ) ) {
			throw new RuntimeException( 'author_alias_update_failed' );
		}

		if ( $make_pseudonyms ) {
			$sql     = $this->author_sync_db( $wpdb, 'prepare', array( $aliases_table, $primary_id, $author->name ), 'SELECT id FROM %i WHERE author_id = %d AND alias_name = %s LIMIT 1' );
			$aliases = is_string( $sql ) ? $this->author_sync_db( $wpdb, 'rows', array( $sql ) ) : false;
			if ( ! is_array( $aliases ) || count( $aliases ) > 1 ) {
				throw new RuntimeException( 'author_alias_lookup_failed' );
			}
			if ( 1 === count( $aliases ) ) {
				$alias_id = $this->author_list_nonnegative_total( get_object_vars( $aliases[0] )['id'] ?? null );
				if ( null === $alias_id || $alias_id < 1 ) {
					throw new RuntimeException( 'author_alias_lookup_failed' );
				}
			} else {
				$inserted = $wpdb->insert(
					$aliases_table,
					array(
						'author_id'  => $primary_id,
						'alias_name' => $author->name,
						'type'       => 'pseudonym',
					)
				);
				$this->note_author_contention( $wpdb );
				if ( 1 !== $inserted || ! $this->author_profile_driver_is_current( $wpdb ) ) {
					throw new RuntimeException( 'author_alias_insert_failed' );
				}
			}
		}

		if ( ! $this->author_profile_driver_is_current( $wpdb ) || 1 !== $wpdb->delete( $authors_table, array( 'id' => $author->id ), array( '%d' ) ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
			$this->note_author_contention( $wpdb );
			throw new RuntimeException( 'author_delete_failed' );
		}
	}

	/**
	 * Index the rewritten lists again. A failure is mended by the daily run.
	 *
	 * @param list<int> $versions Versions.
	 */
	private function refresh_contents_index( array $versions ): void {
		if ( ! $versions ) {
			return;
		}
		try {
			if ( ! class_exists( 'Free_Library_Contents_Index' ) ) {
				require_once __DIR__ . '/class-free-library-contents-index.php';
			}
			$index = new Free_Library_Contents_Index();
			foreach ( $versions as $version_id ) {
				$index->refresh( Free_Library_Contents_Index::BATCH, $version_id );
			}
		} catch ( Throwable $error ) {
			return;
		}
	}

	/**
	 * Read rows of the plugin's tables, or stop.
	 *
	 * @param mixed       $wpdb   Captured connection.
	 * @param string      $sql    Statement of fixed clauses and typed placeholders.
	 * @param list<mixed> $values Values for the placeholders.
	 * @return list<array<string,mixed>>
	 * @throws RuntimeException When the rows could not be read.
	 */
	private function read( $wpdb, string $sql, array $values ): array {
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed statements of this class, over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$values ), ARRAY_A );
		$this->note_author_contention( $wpdb );
		if ( ! is_array( $rows ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
			throw new RuntimeException( 'author_lookup_failed' );
		}
		return $rows;
	}

	/**
	 * Placeholders for a list of numbers.
	 *
	 * @param array<int,int> $ids Numbers.
	 */
	private function places( array $ids ): string {
		return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * The versions whose lists the index says name one of these people.
	 *
	 * @param mixed     $wpdb Captured connection.
	 * @param list<int> $ids  People.
	 * @return list<int>
	 */
	private function listing_versions( $wpdb, array $ids ): array {
		$rows = $this->read(
			$wpdb,
			'SELECT DISTINCT version_id FROM %i WHERE author_id IN (' . $this->places( $ids ) . ') ORDER BY version_id ASC',
			array_merge( array( Free_Library_Database::instance()->get_table_name( 'version_toc_authors' ) ), $ids )
		);
		return array_map( 'intval', array_column( $rows, 'version_id' ) );
	}

	/**
	 * A fingerprint of everything a trial is worked out from. The lists are read
	 * under a lock, so that none can change between this and the rewriting.
	 *
	 * @param mixed               $wpdb            Captured connection.
	 * @param array<int,stdClass> $people          Locked rows.
	 * @param int                 $primary_id      Person who remains.
	 * @param list<int>           $merge_ids       People merged.
	 * @param bool                $make_pseudonyms Whether names are kept.
	 * @param mixed               $elsewhere       What other plugins say they hold.
	 * @throws RuntimeException When something could not be read.
	 */
	private function state( $wpdb, array $people, int $primary_id, array $merge_ids, bool $make_pseudonyms, $elsewhere ): string {
		$db  = Free_Library_Database::instance();
		$ids = array_keys( $people );
		sort( $ids );
		$rows = array();
		foreach ( $ids as $id ) {
			$rows[] = get_object_vars( $people[ $id ] );
		}
		$identifiers = Free_Library_Author_Identifiers::of( $ids );
		if ( is_wp_error( $identifiers ) ) {
			throw new RuntimeException( 'author_lookup_failed' );
		}
		ksort( $identifiers );
		$aliases  = $this->read( $wpdb, 'SELECT * FROM %i WHERE author_id IN (' . $this->places( $ids ) . ') ORDER BY id ASC', array_merge( array( $db->get_table_name( 'author_aliases' ) ), $ids ) );
		$credits  = $this->read( $wpdb, 'SELECT id, item_id, author_id, author_role, display_name, sort_order FROM %i WHERE author_id IN (' . $this->places( $ids ) . ') ORDER BY id ASC', array_merge( array( $db->get_table_name( 'item_author_relationships' ) ), $ids ) );
		$versions = $this->listing_versions( $wpdb, $ids );
		$lists    = $versions
			? $this->read( $wpdb, 'SELECT version_id, content_revision, draft_content_hash, published_content_hash FROM %i WHERE version_id IN (' . $this->places( $versions ) . ') ORDER BY version_id ASC FOR UPDATE', array_merge( array( $db->get_table_name( 'version_tocs' ) ), $versions ) )
			: array();
		$this->fingerprinted = array_map( 'intval', array_column( $lists, 'version_id' ) );
		return hash( 'sha256', (string) wp_json_encode( array( $primary_id, $merge_ids, $make_pseudonyms, $rows, $identifiers, $aliases, $credits, $lists, $elsewhere ) ) );
	}

	/**
	 * What the merge would do, without doing it.
	 *
	 * @param mixed               $wpdb            Captured connection.
	 * @param array<int,stdClass> $people          Locked rows.
	 * @param int                 $primary_id      Person who remains.
	 * @param list<int>           $merge_ids       People merged.
	 * @param bool                $make_pseudonyms Whether names are kept.
	 * @param int|null            $account         Account to adopt, or null for a conflict.
	 * @param string              $state           Fingerprint.
	 * @param mixed               $elsewhere       What other plugins say they hold.
	 * @return array<string,mixed>
	 * @throws RuntimeException When something could not be read.
	 */
	private function preview( $wpdb, array $people, int $primary_id, array $merge_ids, bool $make_pseudonyms, ?int $account, string $state, $elsewhere ): array {
		$db          = Free_Library_Database::instance();
		$ids         = array_merge( array( $primary_id ), $merge_ids );
		$refused     = null === $account ? $this->failure( 'author_merge_network_identity_conflict' ) : null;
		$identifiers = Free_Library_Author_Identifiers::of( $ids );
		if ( is_wp_error( $identifiers ) ) {
			throw new RuntimeException( 'author_lookup_failed' );
		}
		$aliases = array_fill_keys( $ids, array() );
		foreach ( $this->read( $wpdb, 'SELECT author_id, alias_name FROM %i WHERE author_id IN (' . $this->places( $ids ) . ') ORDER BY id ASC', array_merge( array( $db->get_table_name( 'author_aliases' ) ), $ids ) ) as $row ) {
			$aliases[ (int) $row['author_id'] ][] = Free_Library_Stored_Text::read( $row['alias_name'] );
		}

		// Credits, with the printed name each would be left with by the merge's own expression.
		$kept    = $make_pseudonyms ? "COALESCE(NULLIF(r.display_name, ''), a.name)" : "NULLIF(NULLIF(r.display_name, ''), a.name)";
		$credits = $this->read(
			$wpdb,
			"SELECT r.item_id, r.author_id, r.author_role, r.display_name, {$kept} AS kept FROM %i r INNER JOIN %i a ON a.id = r.author_id WHERE r.author_id IN (" . $this->places( $ids ) . ') ORDER BY r.item_id ASC, r.id ASC',
			array_merge( array( $db->get_table_name( 'item_author_relationships' ), $db->get_table_name( 'authors' ) ), $ids )
		);
		$listed  = $this->read(
			$wpdb,
			'SELECT author_id, version_id, toc_entry_id FROM %i WHERE author_id IN (' . $this->places( $ids ) . ')',
			array_merge( array( $db->get_table_name( 'version_toc_authors' ) ), $ids )
		);

		$works   = array_fill_keys( $ids, array() );
		$entries = array_fill_keys( $ids, array() );
		foreach ( $listed as $row ) {
			$entries[ (int) $row['author_id'] ][ $row['version_id'] . "\n" . $row['toc_entry_id'] ] = true;
		}
		$by_author = array();
		foreach ( $credits as $credit ) {
			$works[ (int) $credit['author_id'] ][ (int) $credit['item_id'] ] = true;
			$by_author[ (int) $credit['author_id'] ][]                       = $credit;
		}

		// The remaining person's credits stand; then the first of the others takes each free place.
		$primary_name = (string) $people[ $primary_id ]->name;
		$standing     = array();
		foreach ( $by_author[ $primary_id ] ?? array() as $credit ) {
			$standing[ $credit['item_id'] . "\n" . strtolower( (string) $credit['author_role'] ) ] = $this->printed( $credit['display_name'], $primary_name );
		}
		$moves    = array();
		$together = array();
		foreach ( $merge_ids as $source_id ) {
			foreach ( $by_author[ $source_id ] ?? array() as $credit ) {
				$key  = $credit['item_id'] . "\n" . strtolower( (string) $credit['author_role'] );
				$move = array(
					'item_id' => (int) $credit['item_id'],
					'role'    => (string) $credit['author_role'],
					'before'  => $this->printed( $credit['display_name'], (string) $people[ $source_id ]->name ),
				);
				if ( isset( $standing[ $key ] ) ) {
					$together[ $key ] = array(
						'item_id' => $move['item_id'],
						'role'    => $move['role'],
					);
				} else {
					$standing[ $key ] = $this->printed( $credit['kept'], $primary_name );
				}
				$move['after'] = $standing[ $key ];
				$moves[]       = $move;
			}
		}

		$contents = array();
		$plan     = array();
		$versions = $this->listing_versions( $wpdb, $merge_ids );
		if ( $versions ) {
			$plan = ( new Free_Library_Version_TOC_Service() )->plan_author_replacement( array_fill_keys( $merge_ids, $primary_id ) );
			if ( is_wp_error( $plan ) ) {
				if ( 'author_merge_busy' === $plan->get_error_code() ) {
					$this->author_contention = true;
					throw new RuntimeException( 'author_merge_busy' );
				}
				$refused ??= 'author_merge_toc_unreadable' === $plan->get_error_code() ? $plan : $this->failure( 'toc' );
				$plan      = null;
			}
		}
		if ( null !== $plan ) {
			$references = ( new Free_Library_TOC_Author_Reference_Guard() )->has_references( $merge_ids, false, array_column( $plan, 'version_id' ) );
			if ( is_wp_error( $references ) ) {
				$refused ??= $this->failure( 'toc_reference_probe_failed' );
			} elseif ( $references ) {
				$refused ??= $this->failure( 'author_merge_toc_references' );
			}
		}

		$version_items = $this->version_items( $wpdb, array_column( $plan ?? array(), 'version_id' ) );
		$lists         = 0;
		foreach ( $plan ?? array() as $list ) {
			$lists += $list['occurrences'] ? 1 : 0;
			foreach ( $list['occurrences'] as $occurrence ) {
				$contents[] = array(
					'item_id'    => $version_items[ $list['version_id'] ] ?? 0,
					'version_id' => $list['version_id'],
					'label'      => $occurrence['label'],
					'printed'    => $occurrence['printed'],
					'draft'      => $occurrence['draft'],
				);
			}
		}

		// What somebody else keeps private is not even counted (ADR-0226). The merge itself still takes it along.
		$untold   = Free_Library_Own_Works::untold( get_current_user_id() );
		$told     = static fn( array $row ): bool => ! isset( $untold[ $row['item_id'] ] );
		$moves    = array_values( array_filter( $moves, $told ) );
		$contents = array_values( array_filter( $contents, $told ) );
		if ( array() !== $untold ) {
			$listed_in = $this->version_items( $wpdb, array_column( $listed, 'version_id' ) );
			foreach ( $ids as $id ) {
				$works[ $id ]   = array_diff_key( $works[ $id ], $untold );
				$entries[ $id ] = array_filter( $entries[ $id ], static fn( string $entry ): bool => ! isset( $untold[ $listed_in[ (int) $entry ] ?? 0 ] ), ARRAY_FILTER_USE_KEY );
			}
		}

		$items = $this->visible_items( $wpdb, array_merge( array_column( $moves, 'item_id' ), array_column( $contents, 'item_id' ) ) );

		$inherited = $this->inherited( $people, $primary_id, $merge_ids );
		$this->inherit_identifiers( $inherited, $identifiers, $primary_id, $merge_ids );
		if ( $account > 0 ) {
			foreach ( $merge_ids as $source_id ) {
				if ( (int) $people[ $source_id ]->network_user_id === $account ) {
					$user                 = get_userdata( $account );
					$inherited['taken'][] = array(
						'what'  => 'account',
						'from'  => $source_id,
						'value' => $user ? mb_substr( (string) $user->display_name, 0, self::TEXT, 'UTF-8' ) : '',
					);
					break;
				}
			}
		}
		if ( ! $make_pseudonyms ) {
			$known = array( mb_strtolower( $primary_name, 'UTF-8' ) => true );
			foreach ( $aliases as $names ) {
				foreach ( $names as $name ) {
					$known[ mb_strtolower( $name, 'UTF-8' ) ] = true;
				}
			}
			foreach ( $merge_ids as $source_id ) {
				$name = Free_Library_Stored_Text::read( $people[ $source_id ]->name );
				if ( ! isset( $known[ mb_strtolower( $name, 'UTF-8' ) ] ) ) {
					$inherited['lost'][] = array(
						'what'  => 'name',
						'from'  => $source_id,
						'value' => mb_substr( $name, 0, self::TEXT, 'UTF-8' ),
					);
				}
			}
		}

		$described = array();
		foreach ( $ids as $id ) {
			$person      = $people[ $id ];
			$described[] = array(
				'id'             => $id,
				'name'           => Free_Library_Stored_Text::read( $person->name ),
				'slug'           => (string) $person->slug,
				'entity_type'    => (string) $person->entity_type,
				'certainty'      => (string) ( $person->certainty ?? 'printed' ),
				'certainty_note' => Free_Library_Stored_Text::read( $person->certainty_note ?? '' ),
				'network'        => (int) ( $person->network_user_id ?? 0 ) > 0,
				'aliases'        => $aliases[ $id ],
				'identifiers'    => (object) ( $identifiers[ $id ] ?? array() ),
				'born'           => (string) ( $person->date_of_birth ?? '' ),
				'died'           => (string) ( $person->date_of_death ?? '' ),
				'has_bio'        => '' !== $this->comparable( 'bio', $person->bio ?? '' ),
				'has_photo'      => '' !== $this->comparable( 'photo', $person->photo_path ?? '' ),
				'works'          => count( $works[ $id ] ),
				'entries'        => count( $entries[ $id ] ),
			);
		}

		$shared = array();
		foreach ( $together as $row ) {
			if ( isset( $items[ $row['item_id'] ] ) ) {
				$shared[] = array(
					'item' => $items[ $row['item_id'] ],
					'role' => $row['role'],
				);
			}
		}

		return array(
			'dry_run'   => true,
			'state'     => $state,
			'people'    => $described,
			'works'     => $this->shown_rows( $moves, $items ),
			'contents'  => array( 'lists' => $lists ) + $this->shown_rows( $contents, $items ),
			'together'  => array_slice( $shared, 0, self::ROWS ),
			'taken'     => $inherited['taken'],
			'lost'      => $inherited['lost'],
			'against'   => $this->against( $people, $identifiers, $ids ),
			'elsewhere' => $elsewhere,
			'refused'   => $refused ? array(
				'code'    => $refused->get_error_code(),
				'message' => $refused->get_error_message(),
			) : null,
		);
	}

	/**
	 * The name readers see for a credit.
	 *
	 * @param mixed  $printed Name printed in this place, if another.
	 * @param string $name    Name of the person.
	 */
	private function printed( $printed, string $name ): string {
		return Free_Library_Stored_Text::read( '' !== trim( (string) $printed ) ? trim( (string) $printed ) : $name );
	}

	/**
	 * Add the identifiers to what is taken over and lost, as their class does it.
	 *
	 * @param array{set:array<string,mixed>,taken:list<array{what:string,from:int,value:string}>,lost:list<array{what:string,from:int,value:string}>} $inherited  Added to.
	 * @param array<int,array<string,string>>                                                                                                       $identifiers By person.
	 * @param int                                                                                                                                   $primary_id Person who remains.
	 * @param list<int>                                                                                                                             $merge_ids  People merged.
	 */
	private function inherit_identifiers( array &$inherited, array $identifiers, int $primary_id, array $merge_ids ): void {
		$held = $identifiers[ $primary_id ] ?? array();
		foreach ( $merge_ids as $source_id ) {
			foreach ( $identifiers[ $source_id ] ?? array() as $scheme => $value ) {
				$entry = array(
					'what'  => 'identifier',
					'from'  => $source_id,
					'value' => $scheme . ': ' . $value,
				);
				if ( ! isset( $held[ $scheme ] ) ) {
					$held[ $scheme ]      = $value;
					$inherited['taken'][] = $entry;
				} elseif ( $held[ $scheme ] !== $value ) {
					$inherited['lost'][] = $entry;
				}
			}
		}
	}

	/**
	 * What speaks against these being one person.
	 *
	 * @param array<int,stdClass>             $people      Rows.
	 * @param array<int,array<string,string>> $identifiers By person.
	 * @param list<int>                       $ids         All of them.
	 * @return list<string>
	 */
	private function against( array $people, array $identifiers, array $ids ): array {
		$against = array();
		foreach ( self::DISTINGUISHING as $scheme ) {
			$values = array();
			foreach ( $ids as $id ) {
				if ( isset( $identifiers[ $id ][ $scheme ] ) ) {
					$values[ $identifiers[ $id ][ $scheme ] ] = true;
				}
			}
			if ( count( $values ) > 1 ) {
				$against[] = 'different_identifier';
				break;
			}
		}
		$confirmed = 0;
		$kinds     = array();
		foreach ( $ids as $id ) {
			$confirmed                             += 'confirmed' === ( $people[ $id ]->certainty ?? '' ) ? 1 : 0;
			$kinds[ (string) $people[ $id ]->entity_type ] = true;
		}
		if ( $confirmed > 1 ) {
			$against[] = 'both_confirmed';
		}
		if ( count( $kinds ) > 1 ) {
			$against[] = 'different_kind';
		}
		return $against;
	}

	/**
	 * The item of each version.
	 *
	 * @param mixed     $wpdb     Captured connection.
	 * @param list<int> $versions Versions.
	 * @return array<int,int>
	 */
	private function version_items( $wpdb, array $versions ): array {
		if ( ! $versions ) {
			return array();
		}
		$rows = $this->read( $wpdb, 'SELECT id, item_id FROM %i WHERE id IN (' . $this->places( $versions ) . ')', array_merge( array( Free_Library_Database::instance()->get_table_name( 'item_versions' ) ), $versions ) );
		return array_map( 'intval', array_column( $rows, 'item_id', 'id' ) );
	}

	/**
	 * The items that may be named to this editor, as they are linked to. Members
	 * keep private files for themselves, so even an administrator does not see
	 * those of others.
	 *
	 * @param mixed     $wpdb Captured connection.
	 * @param list<int> $ids  Items.
	 * @return array<int,array{id:int,title:string,url:string,edit_url:string|null}>
	 */
	private function visible_items( $wpdb, array $ids ): array {
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$base    = $page_id ? get_permalink( $page_id ) : false;
		$items   = array();
		foreach ( $this->read( $wpdb, 'SELECT * FROM %i WHERE id IN (' . $this->places( $ids ) . ')', array_merge( array( Free_Library_Database::instance()->get_table_name( 'items' ) ), $ids ) ) as $row ) {
			$item = (object) $row;
			if ( 'trash' === (string) $item->status
				|| ( 'private' === (string) ( $item->visibility ?? '' ) && (int) ( $item->author_id ?? 0 ) !== get_current_user_id() )
				|| ! free_library_user_can_edit_item( $item ) ) {
				continue;
			}
			$id           = (int) $item->id;
			$items[ $id ] = array(
				'id'       => $id,
				'title'    => Free_Library_Stored_Text::read( $item->title ),
				'url'      => (string) free_library_get_item_public_url( $item ),
				'edit_url' => $base ? user_trailingslashit( trailingslashit( $base ) . 'edit-item/' . $id ) : null,
			);
		}
		return $items;
	}

	/**
	 * The first rows about items that may be named; the rest are only counted.
	 *
	 * @param list<array<string,mixed>> $rows  Rows with an item_id.
	 * @param array<int,array<string,mixed>> $items Items that may be named.
	 * @return array{total:int,hidden:int,rows:list<array<string,mixed>>}
	 */
	private function shown_rows( array $rows, array $items ): array {
		$shown  = array();
		$hidden = 0;
		foreach ( $rows as $row ) {
			$item = $items[ $row['item_id'] ] ?? null;
			if ( null === $item ) {
				++$hidden;
			} elseif ( count( $shown ) < self::ROWS ) {
				unset( $row['item_id'] );
				$shown[] = array( 'item' => $item ) + $row;
			}
		}
		return array(
			'total'  => count( $rows ),
			'hidden' => $hidden,
			'rows'   => $shown,
		);
	}

	/**
	 * Say which item holds a list that stops the merge, where it may be named.
	 *
	 * @param mixed    $wpdb  Captured connection.
	 * @param WP_Error $error Refusal with the version in its data.
	 */
	private function with_item( $wpdb, WP_Error $error ): WP_Error {
		$data    = (array) $error->get_error_data();
		$item_id = $this->version_items( $wpdb, array( (int) $data['version_id'] ) )[ (int) $data['version_id'] ] ?? 0;
		$item    = $this->visible_items( $wpdb, array( $item_id ) )[ $item_id ] ?? null;
		if ( null === $item ) {
			return $error;
		}
		return new WP_Error( $error->get_error_code(), $error->get_error_message(), $data + array( 'item' => $item ) );
	}
}

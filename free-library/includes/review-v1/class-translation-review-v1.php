<?php
/**
 * Translation review contract v1: grants, roles, providers and the person rule.
 *
 * Shared contract source, not a WordPress plugin. Products vendor an audited
 * copy and keep their own storage, routes, policy and data. See README.md.
 *
 * @package iarf-site-platform
 */

if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
	/**
	 * Reads, validates and writes review grants in user meta, and answers what a
	 * person may do with one item in one language.
	 */
	final class IARF_Translation_Review_V1 {
		/** Revision 6 adds the unsupported flag and note on item rows and items, and the review_unsupported_source error; no method changes. */
		const REVISION = 7;

		/** The single user meta row, one value per user. */
		const META_KEY = 'iarf_translation_review_grants';

		/** The most grant entries one user may hold. */
		const MAX_GRANTS = 200;

		/** The two roles, weakest first. */
		const ROLES = array( 'reviewer', 'editor' );

		/** The actions the helper answers. */
		const ACTIONS = array( 'view', 'take', 'save', 'confirm', 'submit', 'publish', 'accept', 'suggest' );

		/** An item's state. */
		const STATES = array( 'missing', 'to_review', 'reviewed' );

		/** An item's flags. */
		const FLAGS = array( 'source_changed', 'has_draft', 'submitted', 'waiting', 'unsupported' );

		/** Queue filters. */
		const FILTERS = array( 'all', 'missing', 'to_review', 'reviewed', 'source_changed', 'has_draft', 'submitted', 'suggestions', 'waiting' );

		/** The intents of `POST items/{ref}`. */
		const INTENTS = array( 'save', 'mark_reviewed', 'submit', 'publish', 'check', 'accept', 'return', 'withdraw', 'discard', 'take_back' );

		/** What a publication says it is: a person's or a model's. */
		const PUBLISH_AS = array( 'person', 'model' );

		/** The results of an intent. */
		const RESULTS = array( 'saved', 'confirmed', 'handed_in', 'published', 'checked', 'accepted', 'returned', 'withdrawn', 'restored', 'discarded', 'queued' );

		/** Why a passage was refused. */
		const PASSAGE_REASONS = array( 'markup_changed', 'not_plain', 'line_breaks', 'empty', 'too_long', 'invalid_text', 'unknown_passage', 'source_changed', 'moved', 'person_passage', 'same_as_live', 'live_changed' );

		/** Every error code and its HTTP status (README section 9). */
		const ERRORS = array(
			'review_not_signed_in'                 => 401,
			'review_forbidden'                     => 403,
			'review_requires_person'               => 403,
			'review_not_found'                     => 404,
			'review_language_unknown'              => 400,
			'review_invalid_request'               => 400,
			'review_conflict'                      => 409,
			'review_source_changed'                => 409,
			'review_passage_changed'               => 409,
			'review_passages_invalid'              => 422,
			'review_state_invalid'                 => 409,
			'review_not_waiting'                   => 409,
			'review_being_applied'                 => 409,
			'review_waiting'                       => 409,
			'review_unsupported_source'            => 409,
			'review_person_version_present'        => 409,
			'review_model_publication_not_granted' => 403,
			'review_rate_limited'                  => 429,
			'review_suggestion_decided'            => 409,
			'review_feature_unavailable'           => 501,
			'review_unavailable'                   => 503,
			'review_grant_invalid'                 => 400,
			'review_grant_limit'                   => 409,
			'review_grant_not_found'               => 404,
			'review_grant_busy'                    => 503,
			'review_grant_newer'                   => 409,
			'assignment_not_found'                 => 404,
			'assignment_invalid'                   => 400,
			'assignment_taken'                     => 409,
			'assignment_item_busy'                 => 409,
			'assignment_state_invalid'             => 409,
			'assignment_conflict'                  => 409,
		);

		/** An assignment's states; the first three are live. */
		const ASSIGNMENT_STATES = array( 'open', 'taken', 'handed_in', 'done', 'given_back', 'lapsed' );

		/** The assignment hook's events. */
		const ASSIGNMENT_EVENTS = array( 'created', 'taken', 'given', 'extended', 'handed_in', 'returned', 'done', 'closed', 'given_back', 'lapsed' );

		/** Optional owner features. */
		const FEATURES = array( 'history', 'suggestions', 'waiting' );

		/** The storage envelope version this copy reads and writes. */
		private const ENVELOPE_VERSION = 1;

		/** The only fields a caller may give to add() and can_give() (README section 3.2). */
		private const CALLER_FIELDS = array( 'language', 'role', 'scope', 'expires_at', 'assignment', 'note' );

		/** The known fields of a stored entry, in canonical order. */
		private const ENTRY_FIELDS = array( 'id', 'language', 'role', 'scope', 'expires_at', 'granted_by', 'granted_at', 'granted_via', 'assignment', 'note' );

		/** Fields a caller may not set through entry() or add(). */
		private const RESERVED_FIELDS = array( 'id', 'granted_by', 'granted_at' );

		/** The owner shape (README section 2). */
		private const OWNER_PATTERN = '/^[a-z][a-z0-9_-]{0,31}$/D';

		/** The kind shape (README section 2). */
		private const KIND_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/D';

		/** The ref shape (README section 2). */
		private const REF_PATTERN = '/^[a-z][a-z0-9_]{0,31}\.[A-Za-z0-9_-]{1,64}$/D';

		/** A UTC time (README section 2). */
		private const TIME_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D';

		/** A grant id made by add(). */
		private const GRANT_ID_PATTERN = '/^g[a-f0-9]{12}$/D';

		/** A provider REST base relative to rest_url(). */
		private const REST_BASE_PATTERN = '/^[a-z0-9-]+\/v[0-9]+(?:\/[a-z0-9-]+)*$/D';

		/**
		 * The validated ledger declaration, once one is declared. While none is,
		 * this stays null and the filter is applied again on the next call.
		 *
		 * @var array{version:int,live:callable}|null
		 */
		private static ?array $ledger_declaration = null;

		/**
		 * Answers of the ledger's live callable, keyed assignment_id:user_id: true
		 * or false when it answered, null when it could not (malformed or throwing).
		 *
		 * @var array<string,bool|null>
		 */
		private static array $ledger_answers = array();

		/**
		 * Forgets the ledger declaration and its answers for this request. Tests
		 * and long-running processes call this between cases; ordinary requests
		 * never need to.
		 */
		public static function reset_request_cache(): void {
			self::$ledger_declaration = null;
			self::$ledger_answers    = array();
		}

		/**
		 * Normalises a BCP 47 tag exactly as the translation contract does, or
		 * returns null instead of throwing.
		 *
		 * @param string $tag Candidate tag.
		 */
		public static function normalize_language( string $tag ): ?string {
			if ( strlen( $tag ) > 35 || 1 !== preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/D', $tag ) ) {
				return null;
			}
			$parts = explode( '-', $tag );
			foreach ( $parts as $index => $part ) {
				$parts[ $index ] = 0 === $index ? strtolower( $part ) : ( 4 === strlen( $part ) && ctype_alpha( $part ) ? ucfirst( strtolower( $part ) ) : ( 2 === strlen( $part ) && ctype_alpha( $part ) ? strtoupper( $part ) : strtolower( $part ) ) );
			}
			return implode( '-', $parts );
		}

		/**
		 * Whether a ref has the contract's shape.
		 *
		 * @param string $ref Candidate ref.
		 */
		public static function valid_ref( string $ref ): bool {
			return 1 === preg_match( self::REF_PATTERN, $ref );
		}

		/**
		 * The kind part of a ref, or null when the ref is malformed.
		 *
		 * @param string $ref Candidate ref.
		 */
		public static function ref_kind( string $ref ): ?string {
			if ( ! self::valid_ref( $ref ) ) {
				return null;
			}
			$parts = explode( '.', $ref, 2 );
			return $parts[0];
		}

		/**
		 * Validates and normalises an item descriptor (README section 2).
		 *
		 * @param array<string,mixed> $item Candidate descriptor.
		 * @return array{language:string,owner:string,kind:string,ref:string,within:list<string>}|null
		 */
		public static function item( array $item ): ?array {
			$language = isset( $item['language'] ) && is_string( $item['language'] ) ? self::normalize_language( $item['language'] ) : null;
			if ( null === $language ) {
				return null;
			}
			$owner = $item['owner'] ?? null;
			$kind  = $item['kind'] ?? null;
			$ref   = $item['ref'] ?? null;
			if ( ! is_string( $owner ) || 1 !== preg_match( self::OWNER_PATTERN, $owner ) ) {
				return null;
			}
			if ( ! is_string( $kind ) || 1 !== preg_match( self::KIND_PATTERN, $kind ) ) {
				return null;
			}
			if ( ! is_string( $ref ) || ! self::valid_ref( $ref ) || self::ref_kind( $ref ) !== $kind ) {
				return null;
			}
			$within = $item['within'] ?? array();
			if ( ! is_array( $within ) || ! array_is_list( $within ) || count( $within ) > 32 ) {
				return null;
			}
			$clean = array();
			foreach ( $within as $ref_within ) {
				if ( ! is_string( $ref_within ) || ! self::valid_ref( $ref_within ) ) {
					return null;
				}
				$clean[] = $ref_within;
			}
			return array(
				'language' => $language,
				'owner'    => $owner,
				'kind'     => $kind,
				'ref'      => $ref,
				'within'   => $clean,
			);
		}

		/**
		 * Validates and normalises a grant entry for writing. The reserved fields
		 * `id`, `granted_by` and `granted_at` are set by add(). Unknown fields are
		 * kept, so a later revision can add one.
		 *
		 * @param array<string,mixed> $entry Candidate entry.
		 * @return array<string,mixed>|null
		 */
		public static function entry( array $entry ): ?array {
			if ( array() !== self::entry_errors( $entry ) ) {
				return null;
			}
			return self::normalise_entry( $entry );
		}

		/**
		 * The caller's valid entries now (README section 3.2 and 3.3). Invalid,
		 * expired and dead-assignment entries are absent; unknown keys stay.
		 *
		 * @param int      $user_id User id.
		 * @param int|null $now     Unix time for tests.
		 * @return list<array<string,mixed>>
		 */
		public static function grants( int $user_id, ?int $now = null ): array {
			if ( $user_id <= 0 ) {
				return array();
			}
			$now = null === $now ? time() : $now;
			return self::entries_from_meta( get_user_meta( $user_id, self::META_KEY, true ), $user_id, $now );
		}

		/**
		 * Whether a valid entry's language and scope cover a valid item, ignoring
		 * time and the ledger (README sections 3.2 and 4).
		 *
		 * @param array<string,mixed> $entry Candidate entry.
		 * @param array<string,mixed> $item  Candidate item descriptor.
		 */
		public static function covers( array $entry, array $item ): bool {
			$clean_entry = self::entry( $entry );
			$clean_item  = self::item( $item );
			if ( null === $clean_entry || null === $clean_item ) {
				return false;
			}
			return self::entry_covers_item( $clean_entry, $clean_item );
		}

		/**
		 * Whether one action is allowed on one item (README section 3.4).
		 *
		 * @param int                 $user_id User id.
		 * @param string              $action  One of ACTIONS.
		 * @param array<string,mixed> $item    Item descriptor.
		 * @param int|null            $now     Unix time for tests.
		 */
		public static function can( int $user_id, string $action, array $item, ?int $now = null ): bool {
			if ( $user_id <= 0 || ! in_array( $action, self::ACTIONS, true ) ) {
				return false;
			}
			$clean = self::item( $item );
			if ( null === $clean ) {
				return false;
			}
			if ( 'suggest' === $action ) {
				// Suggesting needs no grant (README section 3.4): any signed-in
				// person may, except on the English. The owner's visibility
				// rule, the live text and the item's kind are the owner's to
				// check, and decide `can.suggest` on the item.
				$primary = explode( '-', $clean['language'], 2 )[0];
				return 'en' !== $primary;
			}
			$ledger = self::ledger();
			foreach ( self::grants( $user_id, $now ) as $entry ) {
				if ( ! self::entry_covers_item( $entry, $clean ) ) {
					continue;
				}
				if ( 'editor' === $entry['role'] ) {
					if ( 'take' === $action && null !== $entry['assignment'] ) {
						continue;
					}
					return true;
				}
				if ( 'view' === $action ) {
					return true;
				}
				if ( 'take' === $action ) {
					if ( null === $entry['assignment'] ) {
						return true;
					}
					continue;
				}
				if ( in_array( $action, array( 'save', 'confirm', 'submit' ), true ) && ( null !== $entry['assignment'] || null === $ledger ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * The strongest role the user holds in a language, over entries whose
		 * scope could touch the owner when one is given.
		 *
		 * @param int         $user_id  User id.
		 * @param string      $language Language tag.
		 * @param string|null $owner    Owner, or null for the whole language.
		 * @param int|null    $now      Unix time for tests.
		 */
		public static function role( int $user_id, string $language, ?string $owner = null, ?int $now = null ): ?string {
			if ( $user_id <= 0 ) {
				return null;
			}
			$language = self::normalize_language( $language );
			if ( null === $language ) {
				return null;
			}
			if ( null !== $owner && 1 !== preg_match( self::OWNER_PATTERN, $owner ) ) {
				return null;
			}
			$role = null;
			foreach ( self::grants( $user_id, $now ) as $entry ) {
				if ( $entry['language'] !== $language ) {
					continue;
				}
				if ( null !== $owner ) {
					$scope_owner = $entry['scope']['owner'] ?? null;
					if ( null !== $scope_owner && $scope_owner !== $owner ) {
						continue;
					}
				}
				if ( 'editor' === $entry['role'] ) {
					return 'editor';
				}
				$role = 'reviewer';
			}
			return $role;
		}

		/**
		 * Language to strongest role for the user (README section 4).
		 *
		 * @param int      $user_id User id.
		 * @param int|null $now     Unix time for tests.
		 * @return array<string,string>
		 */
		public static function languages( int $user_id, ?int $now = null ): array {
			$languages = array();
			foreach ( self::grants( $user_id, $now ) as $entry ) {
				$language = $entry['language'];
				if ( ! isset( $languages[ $language ] ) || 'editor' === $entry['role'] ) {
					$languages[ $language ] = $entry['role'];
				}
			}
			return $languages;
		}

		/**
		 * The scope summary an owner builds its queries from (README section 4).
		 *
		 * @param int      $user_id  User id.
		 * @param string   $language Language tag.
		 * @param string   $owner    Owner.
		 * @param int|null $now      Unix time for tests.
		 * @return array{all:bool,kinds:list<string>,refs:list<string>,work_refs:list<string>}
		 */
		public static function scopes( int $user_id, string $language, string $owner, ?int $now = null ): array {
			$result = array(
				'all'       => false,
				'kinds'     => array(),
				'refs'      => array(),
				'work_refs' => array(),
			);
			if ( $user_id <= 0 ) {
				return $result;
			}
			$language = self::normalize_language( $language );
			if ( null === $language || 1 !== preg_match( self::OWNER_PATTERN, $owner ) ) {
				return $result;
			}
			$ledger = self::ledger();
			foreach ( self::grants( $user_id, $now ) as $entry ) {
				if ( $entry['language'] !== $language ) {
					continue;
				}
				$scope       = $entry['scope'];
				$scope_owner = $scope['owner'] ?? null;
				if ( null !== $scope_owner && $scope_owner !== $owner ) {
					continue;
				}
				if ( ! isset( $scope['kind'] ) && ! isset( $scope['refs'] ) ) {
					// {} and { "owner" } both cover everything of the owner.
					$result['all'] = true;
				} elseif ( isset( $scope['kind'] ) ) {
					if ( ! in_array( $scope['kind'], $result['kinds'], true ) ) {
						$result['kinds'][] = $scope['kind'];
					}
				} elseif ( is_array( $scope['refs'] ) ) {
					// The same rule as can( 'save' ), applied to the entry itself.
					$may_work = 'editor' === $entry['role'] || null !== $entry['assignment'] || null === $ledger;
					foreach ( $scope['refs'] as $ref ) {
						if ( ! is_string( $ref ) ) {
							continue;
						}
						if ( ! in_array( $ref, $result['refs'], true ) ) {
							$result['refs'][] = $ref;
						}
						if ( $may_work && ! in_array( $ref, $result['work_refs'], true ) ) {
							$result['work_refs'][] = $ref;
						}
					}
				}
			}
			return $result;
		}

		/**
		 * Stores one entry (README section 4). It does not check who may give;
		 * the caller does that with can_give(). It takes only the fields of README
		 * section 3.2 from the caller. An entry equal to an existing one in
		 * language, role, scope and assignment replaces that entry's `expires_at`
		 * and `note` (README section 3.5).
		 *
		 * @param int                 $user_id  User who receives it.
		 * @param array<string,mixed> $entry    Candidate entry.
		 * @param int                 $actor_id Who acts, 0 for the system.
		 * @param string              $via      `person` or `agent`: how the owner saw
		 *                                      the request (README section 3.6). A
		 *                                      caller that does not say claims nothing.
		 * @return array<string,mixed>|WP_Error
		 */
		public static function add( int $user_id, array $entry, int $actor_id, string $via = 'agent' ): array|WP_Error {
			if ( $user_id <= 0 || $actor_id < 0 ) {
				return self::error( 'review_grant_invalid', array( 'fields' => array( 'user_id' ) ) );
			}
			if ( ! in_array( $via, array( 'person', 'agent' ), true ) ) {
				return self::error( 'review_grant_invalid', array( 'fields' => array( 'via' ) ) );
			}
			$unknown = self::unknown_fields( $entry );
			if ( array() !== $unknown ) {
				return self::error( 'review_grant_invalid', array( 'fields' => $unknown ) );
			}
			$errors = self::entry_errors( $entry );
			if ( array() !== $errors ) {
				return self::error( 'review_grant_invalid', array( 'fields' => $errors ) );
			}
			$clean = self::normalise_entry( $entry );
			$now   = time();
			$lock  = self::grant_lock( $user_id );
			if ( $lock instanceof WP_Error ) {
				return $lock;
			}
			try {
				$envelope = self::read_for_write( $user_id );
				if ( $envelope instanceof WP_Error ) {
					return $envelope;
				}
				$entries = self::prune_entries( $envelope['grants'], $user_id, $now );
				foreach ( $entries as $index => $existing ) {
					if ( ! self::same_grant( $existing, $clean ) ) {
						continue;
					}
					if ( $existing['expires_at'] === $clean['expires_at'] && $existing['note'] === $clean['note'] ) {
						return $existing;
					}
					$existing['expires_at'] = $clean['expires_at'];
					$existing['note']       = $clean['note'];
					$entries[ $index ]      = $existing;
					$envelope['grants']     = $entries;
					$failure                = self::store_envelope( $user_id, $envelope );
					return $failure instanceof WP_Error ? $failure : $existing;
				}
				if ( count( $entries ) >= self::MAX_GRANTS ) {
					return self::error( 'review_grant_limit' );
				}
				$stored = array(
					'id'          => 'g' . bin2hex( random_bytes( 6 ) ),
					'language'    => $clean['language'],
					'role'        => $clean['role'],
					'scope'       => $clean['scope'],
					'expires_at'  => $clean['expires_at'],
					'granted_by'  => $actor_id,
					'granted_at'  => self::time_string( $now ),
					'granted_via' => $via,
					'assignment'  => $clean['assignment'],
					'note'        => $clean['note'],
				);
				$entries[]          = $stored;
				$envelope['grants'] = $entries;
				$failure            = self::store_envelope( $user_id, $envelope );
				return $failure instanceof WP_Error ? $failure : $stored;
			} finally {
				self::grant_unlock( $lock );
			}
		}

		/**
		 * Removes one entry by id.
		 *
		 * @param int    $user_id  User id.
		 * @param string $grant_id Entry id.
		 * @return bool|WP_Error False when there is no such entry.
		 */
		public static function withdraw( int $user_id, string $grant_id ): bool|WP_Error {
			if ( $user_id <= 0 || 1 !== preg_match( self::GRANT_ID_PATTERN, $grant_id ) ) {
				return false;
			}
			$now  = time();
			$lock = self::grant_lock( $user_id );
			if ( $lock instanceof WP_Error ) {
				return $lock;
			}
			try {
				$envelope = self::read_for_write( $user_id );
				if ( $envelope instanceof WP_Error ) {
					return $envelope;
				}
				$kept  = array();
				$found = false;
				foreach ( $envelope['grants'] as $raw_entry ) {
					if ( is_array( $raw_entry ) && ( $raw_entry['id'] ?? null ) === $grant_id ) {
						$found = true;
						continue;
					}
					$entry = self::read_entry( $raw_entry, $user_id, $now, true );
					if ( null !== $entry ) {
						$kept[] = $entry;
					}
				}
				if ( ! $found ) {
					return false;
				}
				$envelope['grants'] = $kept;
				$failure            = self::store_envelope( $user_id, $envelope );
				return $failure instanceof WP_Error ? $failure : true;
			} finally {
				self::grant_unlock( $lock );
			}
		}

		/**
		 * Removes every entry made by taking one assignment.
		 *
		 * @param int $user_id       User id.
		 * @param int $assignment_id Assignment id.
		 * @return int|WP_Error Entries removed.
		 */
		public static function withdraw_assignment( int $user_id, int $assignment_id ): int|WP_Error {
			if ( $user_id <= 0 ) {
				return 0;
			}
			$now  = time();
			$lock = self::grant_lock( $user_id );
			if ( $lock instanceof WP_Error ) {
				return $lock;
			}
			try {
				$envelope = self::read_for_write( $user_id );
				if ( $envelope instanceof WP_Error ) {
					return $envelope;
				}
				$kept     = array();
				$removed  = 0;
				$matching = $assignment_id > 0;
				foreach ( $envelope['grants'] as $raw_entry ) {
					if ( $matching && is_array( $raw_entry ) && ( $raw_entry['assignment'] ?? null ) === $assignment_id ) {
						++$removed;
						continue;
					}
					$entry = self::read_entry( $raw_entry, $user_id, $now, true );
					if ( null !== $entry ) {
						$kept[] = $entry;
					}
				}
				if ( $removed > 0 || count( $kept ) !== count( $envelope['grants'] ) ) {
					$envelope['grants'] = $kept;
					$failure            = self::store_envelope( $user_id, $envelope );
					if ( $failure instanceof WP_Error ) {
						return $failure;
					}
				}
				return $removed;
			} finally {
				self::grant_unlock( $lock );
			}
		}

		/**
		 * Drops expired, invalid and dead-assignment entries. An assignment entry
		 * is dead only when a ledger of version 1 or later says so.
		 *
		 * @param int      $user_id User id.
		 * @param int|null $now     Unix time for tests.
		 * @return int|WP_Error Entries removed.
		 */
		public static function prune( int $user_id, ?int $now = null ): int|WP_Error {
			if ( $user_id <= 0 ) {
				return 0;
			}
			$now  = null === $now ? time() : $now;
			$lock = self::grant_lock( $user_id );
			if ( $lock instanceof WP_Error ) {
				return $lock;
			}
			try {
				$envelope = self::read_for_write( $user_id );
				if ( $envelope instanceof WP_Error ) {
					return $envelope;
				}
				$entries = self::prune_entries( $envelope['grants'], $user_id, $now );
				$removed = count( $envelope['grants'] ) - count( $entries );
				if ( $removed > 0 ) {
					$envelope['grants'] = $entries;
					$failure            = self::store_envelope( $user_id, $envelope );
					if ( $failure instanceof WP_Error ) {
						return $failure;
					}
				}
				return $removed;
			} finally {
				self::grant_unlock( $lock );
			}
		}

		/**
		 * Users with valid entries in a language, optionally of one role.
		 *
		 * @param string      $language Language tag.
		 * @param string|null $role     `reviewer`, `editor` or null.
		 * @param int|null    $now      Unix time for tests.
		 * @return list<array{user_id:int,entries:list<array<string,mixed>>}>
		 */
		public static function holders( string $language, ?string $role = null, ?int $now = null ): array {
			$language = self::normalize_language( $language );
			if ( null === $language || ( null !== $role && ! in_array( $role, self::ROLES, true ) ) ) {
				return array();
			}
			global $wpdb;
			$now  = null === $now ? time() : $now;
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", self::META_KEY ), ARRAY_A );
			if ( ! is_array( $rows ) ) {
				return array();
			}
			$holders = array();
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$user_id = (int) ( $row['user_id'] ?? 0 );
				if ( $user_id <= 0 ) {
					continue;
				}
				$entries = self::entries_from_meta( $row['meta_value'] ?? null, $user_id, $now );
				$matched = array();
				foreach ( $entries as $entry ) {
					if ( $entry['language'] === $language && ( null === $role || $entry['role'] === $role ) ) {
						$matched[] = $entry;
					}
				}
				if ( array() !== $matched ) {
					$holders[] = array(
						'user_id' => $user_id,
						'entries' => $matched,
					);
				}
			}
			usort(
				$holders,
				static function ( array $left, array $right ): int {
					return $left['user_id'] <=> $right['user_id'];
				}
			);
			return $holders;
		}

		/**
		 * Whether the actor may give the entry (README section 3.5).
		 *
		 * @param int                 $actor_id       Who gives.
		 * @param array<string,mixed> $entry          Candidate entry.
		 * @param bool                $actor_is_staff Staff give any scope and role.
		 * @param int|null            $now            Unix time for tests.
		 */
		public static function can_give( int $actor_id, array $entry, bool $actor_is_staff, ?int $now = null ): bool {
			if ( array() !== self::unknown_fields( $entry ) ) {
				return false;
			}
			$clean = self::entry( $entry );
			if ( null === $clean ) {
				return false;
			}
			if ( $actor_is_staff ) {
				return true;
			}
			if ( 'reviewer' !== $clean['role'] || null !== $clean['assignment'] ) {
				return false;
			}
			if ( $actor_id <= 0 ) {
				return false;
			}
			$gift_ends = null === $clean['expires_at'] ? null : self::timestamp( $clean['expires_at'] );
			foreach ( self::grants( $actor_id, $now ) as $actor_entry ) {
				if ( 'editor' !== $actor_entry['role'] || null !== $actor_entry['assignment'] ) {
					continue;
				}
				if ( $actor_entry['language'] !== $clean['language'] ) {
					continue;
				}
				if ( ! self::scope_contains( $actor_entry['scope'], $clean['scope'] ) ) {
					continue;
				}
				// An editor's gift ends no later than the editor's own entry.
				if ( null !== $actor_entry['expires_at'] ) {
					$own_end = self::timestamp( $actor_entry['expires_at'] );
					if ( null === $gift_ends || ( null !== $own_end && $gift_ends > $own_end ) ) {
						continue;
					}
				}
				return true;
			}
			return false;
		}

		/**
		 * The person rule (README section 3.6).
		 */
		public static function is_person_request(): bool {
			foreach ( array( 'wp_is_serving_rest_request', 'get_current_user_id', 'wp_validate_auth_cookie', 'wp_verify_nonce' ) as $function ) {
				if ( ! function_exists( $function ) ) {
					return false;
				}
			}
			if ( true !== wp_is_serving_rest_request() ) {
				return false;
			}
			if ( true !== ( $GLOBALS['wp_rest_auth_cookie'] ?? null ) ) {
				return false;
			}
			$current = get_current_user_id();
			if ( $current <= 0 || wp_validate_auth_cookie( '', 'logged_in' ) !== $current ) {
				return false;
			}
			// Like rest_cookie_check_errors(): the header, else the _wpnonce parameter.
			$nonce = $_SERVER['HTTP_X_WP_NONCE'] ?? ( $_REQUEST['_wpnonce'] ?? null ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- This is the nonce check.
			if ( ! is_string( $nonce ) || '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				return false;
			}
			if ( ! empty( $GLOBALS['wp_rest_application_password_uuid'] ) ) {
				return false;
			}
			// Some servers pass Basic credentials only as PHP_AUTH_USER, without the header. An
			// empty value is no credential: nginx's `fastcgi_param HTTP_AUTHORIZATION
			// $http_authorization` passes the header empty on every request that sent none.
			$credentials = array( $_SERVER['HTTP_AUTHORIZATION'] ?? '', $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '', $_SERVER['PHP_AUTH_USER'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only tested for emptiness.
			foreach ( $credentials as $credential ) {
				if ( '' !== trim( (string) $credential ) ) {
					return false;
				}
			}
			return true;
		}

		/**
		 * Owners present on this install (README section 6).
		 *
		 * @param int $min_version Lowest contract revision to keep.
		 * @return list<array<string,mixed>>
		 */
		public static function providers( int $min_version = 1 ): array {
			try {
				$provided = apply_filters( 'iarf_translation_review_providers', array() );
			} catch ( Throwable $error ) {
				return array();
			}
			if ( ! is_array( $provided ) || ! array_is_list( $provided ) ) {
				return array();
			}
			$providers = array();
			$seen      = array();
			foreach ( $provided as $candidate ) {
				$provider = self::valid_provider( $candidate );
				if ( null === $provider ) {
					continue;
				}
				if ( $provider['version'] < $min_version ) {
					continue;
				}
				if ( isset( $seen[ $provider['id'] ] ) ) {
					continue;
				}
				$seen[ $provider['id'] ] = true;
				$providers[]             = $provider;
			}
			usort(
				$providers,
				static function ( array $left, array $right ): int {
					return strcmp( $left['id'], $right['id'] );
				}
			);
			return $providers;
		}

		/**
		 * The ledger declaration, or null when there is no ledger. Until one is
		 * declared the filter is applied again on every call; a declaration is then
		 * cached for the request. A malformed or throwing declaration is present as
		 * version 0 with a live callable that always says no, so it never becomes
		 * "no ledger".
		 *
		 * @return array{version:int,live:callable}|null
		 */
		public static function ledger(): ?array {
			if ( null !== self::$ledger_declaration ) {
				return self::$ledger_declaration;
			}
			try {
				$declaration = apply_filters( 'iarf_translation_review_ledger', null );
			} catch ( Throwable $error ) {
				$declaration = false;
			}
			if ( null === $declaration ) {
				// Nothing declared yet: a ledger may still declare itself later in this request.
				return null;
			}
			if ( is_array( $declaration ) && isset( $declaration['version'], $declaration['live'] ) && is_int( $declaration['version'] ) && $declaration['version'] >= 1 && is_callable( $declaration['live'] ) ) {
				self::$ledger_declaration = array(
					'version' => $declaration['version'],
					'live'    => $declaration['live'],
				);
				return self::$ledger_declaration;
			}
			self::$ledger_declaration = array(
				'version' => 0,
				'live'    => static function ( int $assignment_id, int $user_id ): bool {
					return false;
				},
			);
			return self::$ledger_declaration;
		}

		/**
		 * The invalid known fields of a candidate entry, as field names.
		 *
		 * @param array<string,mixed> $entry Candidate entry.
		 * @return list<string>
		 */
		private static function entry_errors( array $entry ): array {
			$fields = array();
			$language = $entry['language'] ?? null;
			if ( ! is_string( $language ) || null === self::normalize_language( $language ) ) {
				$fields[] = 'language';
			}
			$role = $entry['role'] ?? null;
			if ( ! is_string( $role ) || ! in_array( $role, self::ROLES, true ) ) {
				$fields[] = 'role';
			}
			if ( ! array_key_exists( 'scope', $entry ) || null === self::normalise_scope( $entry['scope'] ) ) {
				$fields[] = 'scope';
			}
			if ( array_key_exists( 'expires_at', $entry ) && null !== $entry['expires_at'] && null === self::timestamp( $entry['expires_at'] ) ) {
				$fields[] = 'expires_at';
			}
			if ( array_key_exists( 'assignment', $entry ) && null !== $entry['assignment'] && ( ! is_int( $entry['assignment'] ) || $entry['assignment'] < 1 ) ) {
				$fields[] = 'assignment';
			}
			if ( array_key_exists( 'note', $entry ) && null === self::note( $entry['note'] ) ) {
				$fields[] = 'note';
			}
			return $fields;
		}

		/**
		 * A validated entry with its known fields normalised and unknown fields
		 * kept in their original order.
		 *
		 * @param array<string,mixed> $entry Validated entry.
		 * @return array<string,mixed>
		 */
		private static function normalise_entry( array $entry ): array {
			$clean = array(
				'language'   => (string) self::normalize_language( (string) $entry['language'] ),
				'role'       => $entry['role'],
				'scope'      => self::normalise_scope( $entry['scope'] ),
				'expires_at' => $entry['expires_at'] ?? null,
				'assignment' => $entry['assignment'] ?? null,
				'note'       => self::note( $entry['note'] ?? '' ),
			);
			foreach ( $entry as $key => $value ) {
				if ( in_array( $key, self::ENTRY_FIELDS, true ) || in_array( $key, self::RESERVED_FIELDS, true ) ) {
					continue;
				}
				$clean[ $key ] = $value;
			}
			return $clean;
		}

		/**
		 * One stored entry, validated for reading, or null.
		 *
		 * Reading keeps an assignment entry only while the ledger says it is live.
		 * Writing drops it only when a ledger of version 1 or later answers false:
		 * a missing, malformed or throwing ledger never costs anyone an entry.
		 *
		 * @param mixed $raw     Decoded entry.
		 * @param int   $user_id Owner of the row.
		 * @param int   $now     Unix time.
		 * @param bool  $writing Whether the entry is read to be written back.
		 * @return array<string,mixed>|null
		 */
		private static function read_entry( $raw, int $user_id, int $now, bool $writing = false ): ?array {
			if ( ! is_array( $raw ) ) {
				return null;
			}
			$id = $raw['id'] ?? null;
			if ( ! is_string( $id ) || 1 !== preg_match( self::GRANT_ID_PATTERN, $id ) ) {
				return null;
			}
			$language = isset( $raw['language'] ) && is_string( $raw['language'] ) ? self::normalize_language( $raw['language'] ) : null;
			if ( null === $language ) {
				return null;
			}
			$role = $raw['role'] ?? null;
			if ( ! is_string( $role ) || ! in_array( $role, self::ROLES, true ) ) {
				return null;
			}
			$scope = self::normalise_scope( $raw['scope'] ?? null );
			if ( null === $scope ) {
				return null;
			}
			$expires = $raw['expires_at'] ?? null;
			if ( null !== $expires ) {
				$expires_at = self::timestamp( $expires );
				if ( null === $expires_at || $expires_at <= $now ) {
					return null;
				}
			}
			$granted_by = $raw['granted_by'] ?? null;
			if ( ! is_int( $granted_by ) || $granted_by < 0 ) {
				return null;
			}
			$granted_at = $raw['granted_at'] ?? null;
			if ( null === self::timestamp( $granted_at ) ) {
				return null;
			}
			// An entry stored before the field existed was made from a browser screen
			// (README section 3.2): it reads as a person's.
			$granted_via = $raw['granted_via'] ?? 'person';
			if ( ! in_array( $granted_via, array( 'person', 'agent' ), true ) ) {
				return null;
			}
			$assignment = $raw['assignment'] ?? null;
			if ( null !== $assignment && ( ! is_int( $assignment ) || $assignment < 1 ) ) {
				return null;
			}
			$note = self::note( $raw['note'] ?? null );
			if ( null === $note ) {
				return null;
			}
			if ( null !== $assignment ) {
				$state = self::assignment_state( $assignment, $user_id );
				if ( $writing ? false === $state : true !== $state ) {
					return null;
				}
			}
			$clean = array(
				'id'          => $id,
				'language'    => $language,
				'role'        => $role,
				'scope'       => $scope,
				'expires_at'  => $expires,
				'granted_by'  => $granted_by,
				'granted_at'  => (string) $granted_at,
				'granted_via' => $granted_via,
				'assignment'  => $assignment,
				'note'        => $note,
			);
			foreach ( $raw as $key => $value ) {
				if ( ! is_string( $key ) || in_array( $key, self::ENTRY_FIELDS, true ) ) {
					continue;
				}
				$clean[ $key ] = $value;
			}
			return $clean;
		}

		/**
		 * Every valid entry in one raw meta value.
		 *
		 * @param mixed $raw     Raw meta value.
		 * @param int   $user_id Row owner.
		 * @param int   $now     Unix time.
		 * @return list<array<string,mixed>>
		 */
		private static function entries_from_meta( $raw, int $user_id, int $now ): array {
			$envelope = self::decode_envelope( $raw );
			if ( null === $envelope ) {
				return array();
			}
			$entries = array();
			foreach ( $envelope['grants'] as $candidate ) {
				$entry = self::read_entry( $candidate, $user_id, $now );
				if ( null !== $entry ) {
					$entries[] = $entry;
				}
			}
			return $entries;
		}

		/**
		 * A decoded storage envelope, or null when the value is not one.
		 *
		 * @param mixed $raw Raw meta value.
		 * @return array<string,mixed>|null
		 */
		private static function decode_envelope( $raw ): ?array {
			if ( ! is_string( $raw ) || '' === $raw ) {
				return null;
			}
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) || ! isset( $decoded['v'], $decoded['grants'] ) || self::ENVELOPE_VERSION !== $decoded['v'] || ! is_array( $decoded['grants'] ) || ! array_is_list( $decoded['grants'] ) ) {
				return null;
			}
			return $decoded;
		}

		/**
		 * The user's envelope to change, read from the database with the meta
		 * cache cleared, keeping unknown envelope keys. An envelope written by a
		 * newer copy (a `v` above this copy's) is never changed: the answer is
		 * review_grant_newer. A corrupt one is replaced.
		 *
		 * @param int $user_id User id.
		 * @return array<string,mixed>|WP_Error
		 */
		private static function read_for_write( int $user_id ): array|WP_Error {
			wp_cache_delete( $user_id, 'user_meta' );
			$raw     = get_user_meta( $user_id, self::META_KEY, true );
			$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
			$envelope = is_array( $decoded ) ? $decoded : array();
			$version  = $envelope['v'] ?? null;
			if ( ( is_int( $version ) || is_float( $version ) ) && $version > self::ENVELOPE_VERSION ) {
				return self::error( 'review_grant_newer' );
			}
			if ( ! isset( $envelope['grants'] ) || ! is_array( $envelope['grants'] ) || ! array_is_list( $envelope['grants'] ) ) {
				$envelope['grants'] = array();
			}
			$envelope['v'] = self::ENVELOPE_VERSION;
			return $envelope;
		}

		/**
		 * Writes the envelope back and checks that it stuck. update_user_meta()
		 * answers false for a value that did not change as well as for a failure,
		 * so only a stored value that differs from what was written is an error.
		 *
		 * @param int                 $user_id  User id.
		 * @param array<string,mixed> $envelope Envelope to store.
		 */
		private static function store_envelope( int $user_id, array $envelope ): ?WP_Error {
			$envelope['v'] = self::ENVELOPE_VERSION;
			$json          = self::encode( $envelope );
			if ( null === $json ) {
				return self::error( 'review_grant_busy' );
			}
			if ( false === update_user_meta( $user_id, self::META_KEY, wp_slash( $json ) ) ) {
				wp_cache_delete( $user_id, 'user_meta' );
				if ( get_user_meta( $user_id, self::META_KEY, true ) !== $json ) {
					return self::error( 'review_grant_busy' );
				}
			}
			return null;
		}

		/**
		 * The fields of a candidate entry that a caller may not give.
		 *
		 * @param array<mixed> $entry Candidate entry.
		 * @return list<string>
		 */
		private static function unknown_fields( array $entry ): array {
			$unknown = array();
			foreach ( array_keys( $entry ) as $key ) {
				if ( ! in_array( $key, self::CALLER_FIELDS, true ) ) {
					$unknown[] = (string) $key;
				}
			}
			return $unknown;
		}

		/**
		 * Drops every entry read_entry() refuses when writing.
		 *
		 * @param array<mixed> $entries Raw entries.
		 * @param int          $user_id Row owner.
		 * @param int          $now     Unix time.
		 * @return list<array<string,mixed>>
		 */
		private static function prune_entries( array $entries, int $user_id, int $now ): array {
			$kept = array();
			foreach ( $entries as $candidate ) {
				$entry = self::read_entry( $candidate, $user_id, $now, true );
				if ( null !== $entry ) {
					$kept[] = $entry;
				}
			}
			return $kept;
		}

		/**
		 * Whether two valid entries carry the same language, role, scope and
		 * assignment, so add() returns the existing one.
		 *
		 * @param array<string,mixed> $stored Stored entry.
		 * @param array<string,mixed> $clean  Candidate entry.
		 */
		private static function same_grant( array $stored, array $clean ): bool {
			if ( $stored['language'] !== $clean['language'] || $stored['role'] !== $clean['role'] || $stored['assignment'] !== $clean['assignment'] ) {
				return false;
			}
			return self::same_scope( $stored['scope'], $clean['scope'] );
		}

		/**
		 * Whether two validated scopes are equal, treating refs as sets.
		 *
		 * @param array<string,mixed> $left  Scope.
		 * @param array<string,mixed> $right Scope.
		 */
		private static function same_scope( array $left, array $right ): bool {
			if ( ( $left['owner'] ?? null ) !== ( $right['owner'] ?? null ) || ( $left['kind'] ?? null ) !== ( $right['kind'] ?? null ) ) {
				return false;
			}
			$left_refs  = $left['refs'] ?? null;
			$right_refs = $right['refs'] ?? null;
			if ( null === $left_refs || null === $right_refs ) {
				return null === $left_refs && null === $right_refs;
			}
			if ( ! is_array( $left_refs ) || ! is_array( $right_refs ) ) {
				return false;
			}
			sort( $left_refs );
			sort( $right_refs );
			return $left_refs === $right_refs;
		}

		/**
		 * Whether a normalised entry covers a normalised item by language and
		 * scope alone (README section 3.2).
		 *
		 * @param array<string,mixed> $entry Normalised entry.
		 * @param array{language:string,owner:string,kind:string,ref:string,within:list<string>} $item Normalised item.
		 */
		private static function entry_covers_item( array $entry, array $item ): bool {
			return $entry['language'] === $item['language'] && self::scope_covers( $entry['scope'], $item );
		}

		/**
		 * Whether a validated scope covers a normalised item.
		 *
		 * @param array<string,mixed>                                    $scope Validated scope.
		 * @param array{language:string,owner:string,kind:string,ref:string,within:list<string>} $item Item.
		 */
		private static function scope_covers( array $scope, array $item ): bool {
			if ( array() === $scope ) {
				return true;
			}
			if ( ( $scope['owner'] ?? null ) !== $item['owner'] ) {
				return false;
			}
			if ( isset( $scope['kind'] ) ) {
				// A kind covers its own items and what lies within things of that kind.
				if ( $scope['kind'] === $item['kind'] ) {
					return true;
				}
				foreach ( $item['within'] as $ref ) {
					if ( self::ref_kind( $ref ) === $scope['kind'] ) {
						return true;
					}
				}
				return false;
			}
			if ( isset( $scope['refs'] ) && is_array( $scope['refs'] ) ) {
				if ( in_array( $item['ref'], $scope['refs'], true ) ) {
					return true;
				}
				foreach ( $item['within'] as $ref ) {
					if ( in_array( $ref, $scope['refs'], true ) ) {
						return true;
					}
				}
				return false;
			}
			return true;
		}

		/**
		 * Whether an editor's scope contains a candidate reviewer scope (README
		 * section 3.5).
		 *
		 * @param array<string,mixed> $outer Editor's scope.
		 * @param array<string,mixed> $inner Candidate scope.
		 */
		private static function scope_contains( array $outer, array $inner ): bool {
			if ( array() === $outer ) {
				return true;
			}
			if ( array() === $inner || ( $outer['owner'] ?? null ) !== ( $inner['owner'] ?? null ) ) {
				return false;
			}
			if ( isset( $outer['kind'] ) ) {
				return isset( $inner['kind'] ) && $inner['kind'] === $outer['kind'];
			}
			if ( isset( $outer['refs'] ) && is_array( $outer['refs'] ) ) {
				if ( ! isset( $inner['refs'] ) || ! is_array( $inner['refs'] ) ) {
					return false;
				}
				foreach ( $inner['refs'] as $ref ) {
					if ( ! in_array( $ref, $outer['refs'], true ) ) {
						return false;
					}
				}
				return true;
			}
			return true;
		}

		/**
		 * A validated scope, normalised, or null.
		 *
		 * @param mixed $scope Candidate scope.
		 * @return array<string,mixed>|null
		 */
		private static function normalise_scope( $scope ): ?array {
			if ( ! is_array( $scope ) ) {
				return null;
			}
			if ( array() === $scope ) {
				return array();
			}
			if ( array_is_list( $scope ) ) {
				return null;
			}
			$keys = array_keys( $scope );
			sort( $keys );
			$owner = $scope['owner'] ?? null;
			if ( ! is_string( $owner ) || 1 !== preg_match( self::OWNER_PATTERN, $owner ) ) {
				return null;
			}
			if ( array( 'owner' ) === $keys ) {
				return array( 'owner' => $owner );
			}
			if ( array( 'kind', 'owner' ) === $keys ) {
				$kind = $scope['kind'];
				if ( ! is_string( $kind ) || 1 !== preg_match( self::KIND_PATTERN, $kind ) ) {
					return null;
				}
				return array(
					'owner' => $owner,
					'kind'  => $kind,
				);
			}
			if ( array( 'owner', 'refs' ) === $keys ) {
				$refs = $scope['refs'];
				if ( ! is_array( $refs ) || ! array_is_list( $refs ) || count( $refs ) < 1 || count( $refs ) > 200 ) {
					return null;
				}
				$clean = array();
				foreach ( $refs as $ref ) {
					if ( ! is_string( $ref ) || ! self::valid_ref( $ref ) ) {
						return null;
					}
					$clean[] = $ref;
				}
				if ( count( array_unique( $clean ) ) !== count( $clean ) ) {
					return null;
				}
				return array(
					'owner' => $owner,
					'refs'  => $clean,
				);
			}
			return null;
		}

		/**
		 * One provider registration, validated, or null.
		 *
		 * @param mixed $candidate Candidate registration.
		 * @return array<string,mixed>|null
		 */
		private static function valid_provider( $candidate ): ?array {
			if ( ! is_array( $candidate ) ) {
				return null;
			}
			$expected = array( 'id', 'label', 'version', 'rest_base', 'kinds', 'features', 'rows' );
			$keys     = array_keys( $candidate );
			sort( $keys );
			sort( $expected );
			if ( $keys !== $expected ) {
				return null;
			}
			$id = $candidate['id'];
			if ( ! is_string( $id ) || 1 !== preg_match( self::OWNER_PATTERN, $id ) ) {
				return null;
			}
			$label = self::plain_string( $candidate['label'], 60 );
			if ( null === $label ) {
				return null;
			}
			$version = $candidate['version'];
			if ( ! is_int( $version ) || $version < 1 ) {
				return null;
			}
			$rest_base = $candidate['rest_base'];
			if ( ! is_string( $rest_base ) || 1 !== preg_match( self::REST_BASE_PATTERN, $rest_base ) ) {
				return null;
			}
			$kinds = $candidate['kinds'];
			if ( ! is_array( $kinds ) || ! array_is_list( $kinds ) || count( $kinds ) < 1 || count( $kinds ) > 16 ) {
				return null;
			}
			$clean_kinds = array();
			foreach ( $kinds as $kind ) {
				if ( ! is_array( $kind ) ) {
					return null;
				}
				$kind_keys = array_keys( $kind );
				sort( $kind_keys );
				if ( array( 'kind', 'label', 'opens' ) !== $kind_keys ) {
					return null;
				}
				$kind_name = $kind['kind'];
				if ( ! is_string( $kind_name ) || 1 !== preg_match( self::KIND_PATTERN, $kind_name ) ) {
					return null;
				}
				$kind_label = self::plain_string( $kind['label'], 60 );
				if ( null === $kind_label || ! in_array( $kind['opens'], array( 'editor', 'link' ), true ) ) {
					return null;
				}
				$clean_kinds[] = array(
					'kind'  => $kind_name,
					'label' => $kind_label,
					'opens' => $kind['opens'],
				);
			}
			$features = $candidate['features'];
			if ( ! is_array( $features ) || ! array_is_list( $features ) || count( $features ) > count( self::FEATURES ) || count( array_unique( $features ) ) !== count( $features ) ) {
				return null;
			}
			foreach ( $features as $feature ) {
				if ( ! is_string( $feature ) || ! in_array( $feature, self::FEATURES, true ) ) {
					return null;
				}
			}
			if ( ! is_callable( $candidate['rows'] ) ) {
				return null;
			}
			return array(
				'id'        => $id,
				'label'     => $label,
				'version'   => $version,
				'rest_base' => $rest_base,
				'kinds'     => $clean_kinds,
				'features'  => $features,
				'rows'      => $candidate['rows'],
			);
		}

		/**
		 * A plain human string of 1 to $max code points, or null. Markup,
		 * control characters and invalid UTF-8 are refused, never truncated.
		 *
		 * @param mixed $value Candidate.
		 * @param int   $max   Maximum code points.
		 */
		private static function plain_string( $value, int $max ): ?string {
			if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return null;
			}
			if ( 1 === preg_match( '/[<>\p{Cc}\p{Cf}]/u', $value ) ) {
				return null;
			}
			$length = self::text_length( $value );
			if ( $length < 1 || $length > $max ) {
				return null;
			}
			return $value;
		}

		/**
		 * A grant note: plain text, valid UTF-8, at most 500 characters.
		 *
		 * @param mixed $value Candidate note.
		 */
		private static function note( $value ): ?string {
			if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return null;
			}
			if ( self::text_length( $value ) > 500 ) {
				return null;
			}
			return $value;
		}

		/**
		 * Unicode code points in a valid UTF-8 string.
		 *
		 * @param string $value Valid UTF-8.
		 */
		private static function text_length( string $value ): int {
			if ( function_exists( 'mb_strlen' ) ) {
				return mb_strlen( $value, 'UTF-8' );
			}
			$count = preg_match_all( '/./us', $value );
			return false === $count ? PHP_INT_MAX : $count;
		}

		/**
		 * The Unix time of a UTC time string, or null when it is malformed.
		 *
		 * @param mixed $value Candidate time.
		 */
		private static function timestamp( $value ): ?int {
			if ( ! is_string( $value ) || 1 !== preg_match( self::TIME_PATTERN, $value ) ) {
				return null;
			}
			$date = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i:s\Z', $value, new DateTimeZone( 'UTC' ) );
			if ( false === $date || $date->format( 'Y-m-d\TH:i:s\Z' ) !== $value ) {
				return null;
			}
			return $date->getTimestamp();
		}

		/**
		 * A UTC time string for a Unix time.
		 *
		 * @param int $timestamp Unix time.
		 */
		private static function time_string( int $timestamp ): string {
			return gmdate( 'Y-m-d\TH:i:s\Z', $timestamp );
		}

		/**
		 * What the ledger says about one assignment and user, cached once a ledger
		 * is declared: true (live), false (not live), or null when there is no
		 * ledger or it cannot answer (malformed, throwing, not a boolean).
		 *
		 * @param int $assignment_id Assignment id.
		 * @param int $user_id       User id.
		 */
		private static function assignment_state( int $assignment_id, int $user_id ): ?bool {
			$ledger = self::ledger();
			if ( null === $ledger ) {
				return null;
			}
			$key = $assignment_id . ':' . $user_id;
			if ( array_key_exists( $key, self::$ledger_answers ) ) {
				return self::$ledger_answers[ $key ];
			}
			$state = null;
			if ( $ledger['version'] >= 1 ) {
				try {
					$answer = ( $ledger['live'] )( $assignment_id, $user_id );
					$state  = is_bool( $answer ) ? $answer : null;
				} catch ( Throwable $error ) {
					$state = null;
				}
			}
			self::$ledger_answers[ $key ] = $state;
			return $state;
		}

		/**
		 * Takes the user's named grant lock for five seconds.
		 *
		 * @param int $user_id User id.
		 * @return string|WP_Error The lock name, or review_grant_busy.
		 */
		private static function grant_lock( int $user_id ): string|WP_Error {
			global $wpdb;
			$name   = 'iarf_review_grants_' . $user_id;
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) );
			if ( 1 !== (int) $locked ) {
				return self::error( 'review_grant_busy' );
			}
			return $name;
		}

		/**
		 * Releases a grant lock.
		 *
		 * @param mixed $name Lock name returned by grant_lock().
		 */
		private static function grant_unlock( $name ): void {
			global $wpdb;
			if ( is_string( $name ) && '' !== $name ) {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
			}
		}

		/**
		 * A WordPress error with the contract's status.
		 *
		 * @param string              $code Error code.
		 * @param array<string,mixed> $data Extra data beyond status.
		 */
		private static function error( string $code, array $data = array() ): WP_Error {
			$status = self::ERRORS[ $code ] ?? 400;
			return new WP_Error( $code, $code, array_merge( array( 'status' => $status ), $data ) );
		}

		/**
		 * JSON for storage, or null when it cannot be encoded (nothing is then
		 * written). Callers pass the result through wp_slash(): update_user_meta()
		 * unslashes its value, which would strip the backslashes JSON needs for a
		 * quote or a backslash in a note and leave the envelope unreadable.
		 *
		 * @param array<string,mixed> $value Envelope.
		 */
		private static function encode( array $value ): ?string {
			$json = wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			return is_string( $json ) ? $json : null;
		}
	}
}

if ( ! function_exists( 'iarf_translation_review_ready_v1' ) ) {
	/**
	 * Whether this copy is new enough and has every method the caller uses.
	 *
	 * @param int           $revision Lowest contract revision accepted.
	 * @param array<mixed> $methods  Public static method names the caller uses.
	 */
	function iarf_translation_review_ready_v1( int $revision = 1, array $methods = array() ): bool {
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			return false;
		}
		if ( IARF_Translation_Review_V1::REVISION < $revision ) {
			return false;
		}
		foreach ( $methods as $method ) {
			if ( ! is_string( $method ) || ! method_exists( 'IARF_Translation_Review_V1', $method ) ) {
				return false;
			}
			$reflection = new ReflectionMethod( 'IARF_Translation_Review_V1', $method );
			if ( ! $reflection->isPublic() || ! $reflection->isStatic() ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'iarf_translation_review_can_v1' ) ) {
	/**
	 * Whether the user may do the action, delegating to the loaded helper.
	 *
	 * @param int                 $user_id User id.
	 * @param string              $action  One of ACTIONS.
	 * @param array<string,mixed> $item    Item descriptor.
	 */
	function iarf_translation_review_can_v1( int $user_id, string $action, array $item ): bool {
		if ( ! iarf_translation_review_ready_v1() ) {
			return false;
		}
		return IARF_Translation_Review_V1::can( $user_id, $action, $item );
	}
}

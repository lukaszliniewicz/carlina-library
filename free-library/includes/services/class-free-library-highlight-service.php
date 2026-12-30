<?php
/**
 * Bounded homepage highlight registry and presentation settings.
 *
 * One non-autoloaded WordPress option (`free_library_highlights`) owns both
 * the display settings and the curated item-ID registry. There is no DDL, no
 * item-table write, no date/revision change, and no activity broadcast: every
 * mutation touches only this option and then invalidates the public cache
 * version so anonymous item-list caches cannot serve stale highlight flags.
 *
 * Concurrent mutations use the existing fixed MySQL/MariaDB named lock
 * with zero-wait original-session ownership and a fresh re-read inside it.
 * Only editors and administrators may read the edit projection or mutate state; the public
 * projection always returns the public contract and never leaks private
 * metadata or hidden/draft/ineligible items.
 *
 * Display order is newest-highlighted-first: the registry appends each newly
 * highlighted ID, and both projections sort by reversed registry position,
 * never by catalogue `date_created`. An explicit `include` bypasses the
 * default discovery predicates for `parent_id`, `is_unlisted`, and the
 * primary-type catalogue flags, so the public projection re-proves
 * top-level, listed, and catalogue-type (`show_in_catalogue = 1` and
 * `is_subsidiary = 0`) eligibility after the single batched canonical list
 * call. The display limit is applied after those exclusions.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Settings_Lock' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-settings-lock.php';
}

/**
 * Bounded option-backed highlight registry.
 */
class Free_Library_Highlight_Service {
	const OPTION_NAME   = 'free_library_highlights';
	const DEFAULT_MODE  = 'carousel';
	const DEFAULT_LIMIT = 8;
	const LIMIT_MIN     = 1;
	const LIMIT_MAX     = 24;
	const REGISTRY_MAX  = 100;

	/**
	 * Request-local raw state cache. Null means unloaded.
	 *
	 * @var array{enabled:bool,mode:string,limit:int,ids:list<int>}|WP_Error|null
	 */
	private static $request_state = null;

	/**
	 * Whether the request-local state has been loaded.
	 *
	 * @var bool
	 */
	private static $request_state_loaded = false;

	/**
	 * Return the default state used when the option is absent.
	 *
	 * @return array{enabled:bool,mode:string,limit:int,ids:list<int>}
	 */
	public static function default_state() {
		return array(
			'enabled' => false,
			'mode'    => self::DEFAULT_MODE,
			'limit'   => self::DEFAULT_LIMIT,
			'ids'     => array(),
		);
	}

	/**
	 * Reset the request-local state cache. Used by tests and after writes.
	 *
	 * @return void
	 */
	public static function reset_request_cache() {
		self::$request_state        = null;
		self::$request_state_loaded = false;
	}

	/**
	 * Return whether an explicit actor may curate highlights.
	 *
	 * Only editors and administrators are permitted. Collections are never
	 * highlightable through this service, and ordinary members and
	 * contributors are never authorized.
	 *
	 * @param int $user_id Explicit WordPress user ID.
	 * @return bool
	 */
	public static function user_can_manage_highlights( $user_id = 0 ) {
		if ( ! function_exists( 'free_library_is_editor_or_admin' ) ) {
			return false;
		}
		return free_library_is_editor_or_admin( (int) $user_id );
	}

	/**
	 * Return whether a raw item row may be added to the registry.
	 *
	 * Only published, public, listed, top-level, Library-writable items are
	 * eligible. Unpublished, private, hidden (unlisted), subsidiary (child),
	 * and LMS-owned projections are rejected. Removal of stale selections is
	 * intentionally allowed through a separate path and is not gated here.
	 *
	 * @param mixed $item Raw item row.
	 * @return bool
	 */
	public static function item_is_highlight_eligible( $item ) {
		if ( is_array( $item ) ) {
			$item = (object) $item;
		}
		if ( ! is_object( $item ) || ! isset( $item->id ) || (int) $item->id <= 0 ) {
			return false;
		}
		if ( 'publish' !== (string) ( $item->status ?? '' ) ) {
			return false;
		}
		if ( 'public' !== (string) ( $item->visibility ?? '' ) ) {
			return false;
		}
		if ( ! empty( $item->is_unlisted ) ) {
			return false;
		}
		if ( 0 !== (int) ( $item->parent_id ?? 0 ) ) {
			return false;
		}
		if ( function_exists( 'free_library_assert_item_library_writable' ) ) {
			$writable = free_library_assert_item_library_writable( $item );
			if ( true !== $writable ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Return whether the already-loaded terms prove catalogue eligibility.
	 *
	 * The type-term flags come from SQL and may therefore be integer strings.
	 * Missing or malformed proof fails closed; this helper never performs a
	 * taxonomy query.
	 *
	 * @param array<mixed> $terms Raw related term rows.
	 * @return bool
	 */
	private static function terms_allow_highlight( array $terms ) {
		foreach ( $terms as $term ) {
			if ( is_object( $term ) ) {
				$term = (array) $term;
			}
			if ( ! is_array( $term ) || 'type' !== (string) ( $term['taxonomy'] ?? '' ) ) {
				continue;
			}
			if (
				self::is_sql_flag( $term['show_in_catalogue'] ?? null, 1 )
				&& self::is_sql_flag( $term['is_subsidiary'] ?? null, 0 )
			) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Compare one SQL flag without accepting arbitrary truthy values.
	 *
	 * @param mixed $value Flag value.
	 * @param int   $expected Expected canonical flag.
	 * @return bool
	 */
	private static function is_sql_flag( $value, $expected ) {
		if ( is_int( $value ) ) {
			return $expected === $value;
		}
		return is_string( $value ) && (string) $expected === $value;
	}

	/**
	 * Read and normalize the stored state, fail-closed on corruption.
	 *
	 * @return array{enabled:bool,mode:string,limit:int,ids:list<int>}|WP_Error
	 */
	public static function read_state() {
		if ( self::$request_state_loaded ) {
			return self::$request_state;
		}
		$raw = get_option( 'free_library_highlights', false );
		if ( false === $raw ) {
			self::$request_state = self::default_state();
		} else {
			self::$request_state = self::normalize_stored_state( $raw );
		}
		self::$request_state_loaded = true;
		return self::$request_state;
	}

	/**
	 * Return the public bootstrap settings with a pure option read.
	 *
	 * This performs no item query and no write: corrupt state fails closed
	 * to the disabled default. The bootstrap exposes settings only, never
	 * the curated ID registry.
	 *
	 * @return array{enabled:bool,mode:string,limit:int}
	 */
	public static function get_bootstrap_settings() {
		$state = self::read_state();
		if ( is_wp_error( $state ) ) {
			return self::default_settings();
		}
		return self::public_settings( $state );
	}

	/**
	 * Whether the last public highlight read was complete.
	 *
	 * False when the registry could not be read or an item read could not
	 * classify LMS-owned candidates, so a degraded answer is never cached.
	 *
	 * @var bool
	 */
	private static bool $public_read_complete = true;

	/**
	 * Say whether the last resolve_highlights() answer may be kept in a shared cache.
	 *
	 * @return bool True when that answer was complete.
	 */
	public static function last_public_read_complete(): bool {
		return self::$public_read_complete;
	}

	/**
	 * Resolve the public or edit highlights projection.
	 *
	 * The view projection never requires authentication and never exposes
	 * more than the public settings plus the policy-filtered,
	 * newest-highlighted-first, limit-sliced selection. The edit projection
	 * requires an editor/administrator actor and additionally returns every
	 * selected readable item in newest-highlighted-first order (up to the
	 * hard registry maximum), including selections that are currently
	 * ineligible or hidden by the disabled configuration, so a manager can
	 * curate and remove stale entries.
	 *
	 * @param string $context Either 'view' or 'edit'.
	 * @param int    $actor_id Explicit WordPress user ID.
	 * @param mixed  $lang Optional requested content language.
	 * @return array{settings:array{enabled:bool,mode:string,limit:int},items:array<int,array<string,mixed>>}|WP_Error
	 */
	public static function resolve_highlights( $context = 'view', $actor_id = 0, $lang = '' ) {
		self::$public_read_complete = true;
		$is_edit                    = ( 'edit' === $context );
		if ( $is_edit ) {
			$authorized = self::authorize_manager( $actor_id );
			if ( is_wp_error( $authorized ) ) {
				return $authorized;
			}
		}
		$state = self::read_state();
		if ( is_wp_error( $state ) ) {
			if ( $is_edit ) {
				return $state;
			}
			self::$public_read_complete = false;
			return array(
				'settings' => self::default_settings(),
				'items'    => array(),
			);
		}
		$settings = self::public_settings( $state );
		$language = self::normalize_lang( $lang );
		if ( $is_edit ) {
			return array(
				'settings' => $settings,
				'items'    => self::resolve_edit_items( $state['ids'], $language ),
			);
		}
		if ( ! $state['enabled'] || empty( $state['ids'] ) ) {
			return array(
				'settings' => $settings,
				'items'    => array(),
			);
		}
		return array(
			'settings' => $settings,
			'items'    => self::resolve_public_items( $state['ids'], $state['limit'], $language ),
		);
	}

	/**
	 * Update the display settings with an explicit partial command.
	 *
	 * Only the `enabled`, `mode`, and `limit` keys are accepted; unknown
	 * keys, invalid types, and out-of-range limits are rejected without a
	 * write. The curated registry is preserved untouched.
	 *
	 * @param mixed $data Partial settings command.
	 * @param int   $actor_id Explicit WordPress user ID.
	 * @return array{settings:array{enabled:bool,mode:string,limit:int}}|WP_Error
	 */
	public static function update_settings( $data, $actor_id ) {
		$authorized = self::authorize_manager( $actor_id );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		$normalized = self::normalize_settings_input( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$lock = self::acquire_lock();
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			$current = self::read_state_fresh( $lock );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$next = $current['state'];
			foreach ( $normalized as $key => $value ) {
				$next[ $key ] = $value;
			}
			if ( $next === $current['state'] ) {
				$admitted = self::admit_owner( $lock );
				if ( is_wp_error( $admitted ) ) {
					return $admitted;
				}
				self::commit_request_state( $next );
				return array( 'settings' => self::public_settings( $next ) );
			}
			$stored = self::write_state( $next, $lock );
			if ( is_wp_error( $stored ) ) {
				return $stored;
			}
			$admitted = self::admit_owner( $lock );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			self::commit_request_state( $next );
			$admitted = self::admit_owner( $lock );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			self::invalidate_caches();
			$admitted = self::admit_owner( $lock );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			return array( 'settings' => self::public_settings( $next ) );
		} catch ( Throwable $error ) {
			self::reset_request_cache();
			return self::database_error( 'highlight_persist_failed', __( 'The highlight state could not be saved.', 'free-library' ) );
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Add or remove one item in the curated registry.
	 *
	 * The command accepts only `{highlighted: boolean}` and is idempotent:
	 * repeating the current state performs no write. Adding requires the
	 * item to exist and to be highlight-eligible; removing a stale or
	 * deleted selection is always permitted so managers can clean up. No
	 * item row is touched.
	 *
	 * @param mixed $item_id Library item ID.
	 * @param mixed $data Command payload.
	 * @param int   $actor_id Explicit WordPress user ID.
	 * @return array{id:int,is_highlighted:bool}|WP_Error
	 */
	public static function set_item_highlighted( $item_id, $data, $actor_id ) {
		$authorized = self::authorize_manager( $actor_id );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		if ( ! is_int( $item_id ) || $item_id <= 0 ) {
			return new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( ! is_array( $data ) || array( 'highlighted' ) !== array_keys( $data ) ) {
			return new WP_Error( 'highlight_invalid_command', __( 'The highlight command must contain only the highlighted field.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( ! is_bool( $data['highlighted'] ) ) {
			return new WP_Error( 'highlight_invalid_command', __( 'The highlighted field must be a boolean.', 'free-library' ), array( 'status' => 400 ) );
		}
		$highlighted = $data['highlighted'];
		$lock        = self::acquire_lock();
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			$current = self::read_state_fresh( $lock );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$state   = $current['state'];
			$present = in_array( $item_id, $state['ids'], true );
			if ( $highlighted ) {
				if ( $present ) {
					$admitted = self::admit_owner( $lock );
					if ( is_wp_error( $admitted ) ) {
						return $admitted;
					}
					self::commit_request_state( $state );
					return array(
						'id'             => $item_id,
						'is_highlighted' => true,
					);
				}
				$admitted = self::admit_owner( $lock );
				if ( is_wp_error( $admitted ) ) {
					return $admitted;
				}
				$row      = self::get_item_row( $item_id );
				$admitted = self::admit_owner( $lock );
				if ( is_wp_error( $admitted ) ) {
					return $admitted;
				}
				if ( is_wp_error( $row ) ) {
					return $row;
				}
				if ( null === $row ) {
					return new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
				}
				$admitted = self::admit_owner( $lock );
				if ( is_wp_error( $admitted ) ) {
					return $admitted;
				}
				$eligible = self::item_is_highlight_eligible( $row );
				$admitted = self::admit_owner( $lock );
				if ( is_wp_error( $admitted ) ) {
					return $admitted;
				}
				if ( ! $eligible ) {
					return new WP_Error( 'highlight_not_eligible', __( 'Only published, public, listed, top-level Library items may be highlighted.', 'free-library' ), array( 'status' => 400 ) );
				}
				$admitted = self::admit_owner( $lock );
				if ( is_wp_error( $admitted ) ) {
					return $admitted;
				}
				$catalogue_type = self::item_has_catalogue_type( $item_id );
				$admitted       = self::admit_owner( $lock );
				if ( is_wp_error( $admitted ) ) {
					return $admitted;
				}
				if ( ! $catalogue_type ) {
					return new WP_Error( 'highlight_not_eligible', __( 'Only published, public, listed, top-level Library items may be highlighted.', 'free-library' ), array( 'status' => 400 ) );
				}
				if ( count( $state['ids'] ) >= self::REGISTRY_MAX ) {
					return new WP_Error( 'highlight_registry_full', __( 'The highlight registry already holds the maximum number of items.', 'free-library' ), array( 'status' => 400 ) );
				}
				$state['ids'][] = $item_id;
			} else {
				if ( ! $present ) {
					$admitted = self::admit_owner( $lock );
					if ( is_wp_error( $admitted ) ) {
						return $admitted;
					}
					self::commit_request_state( $state );
					return array(
						'id'             => $item_id,
						'is_highlighted' => false,
					);
				}
				$state['ids'] = array_values( array_diff( $state['ids'], array( $item_id ) ) );
			}
			$stored = self::write_state( $state, $lock );
			if ( is_wp_error( $stored ) ) {
				return $stored;
			}
			$admitted = self::admit_owner( $lock );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			self::commit_request_state( $state );
			$admitted = self::admit_owner( $lock );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			self::invalidate_caches();
			$admitted = self::admit_owner( $lock );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			return array(
				'id'             => $item_id,
				'is_highlighted' => $highlighted,
			);
		} catch ( Throwable $error ) {
			self::reset_request_cache();
			return self::database_error( 'highlight_persist_failed', __( 'The highlight state could not be saved.', 'free-library' ) );
		} finally {
			self::release_lock( $lock );
		}
	}

	/**
	 * Decorate one standard item response with highlight presentation data.
	 *
	 * `is_highlighted` reflects registry membership; `capabilities.highlight`
	 * is true only for editors/administrators on items they may add (eligible)
	 * or remove (currently highlighted, including stale selections), so the
	 * frontend can authorize its buttons without a second request.
	 *
	 * Decoration performs no item-table fetch: registry IDs come from the
	 * request-cached option, and the eligibility check reuses the in-memory
	 * row plus the pure LMS classifier without refetching the item. The raw
	 * item's Library-owned predicate and the already-loaded type-term
	 * proof are both required for add capability. Registry membership remains
	 * sufficient for removal of stale selections, and decoration stays free of
	 * per-item taxonomy queries.
	 *
	 * @param mixed        $data Formatted item response.
	 * @param mixed        $item Raw item row.
	 * @param array<mixed> $terms Raw related term rows.
	 * @return mixed
	 */
	public static function decorate_item_response( $data, $item, array $terms = array() ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$item_id = 0;
		if ( is_object( $item ) && isset( $item->id ) ) {
			$item_id = (int) $item->id;
		} elseif ( is_array( $item ) && isset( $item['id'] ) ) {
			$item_id = (int) $item['id'];
		}
		if ( $item_id <= 0 && isset( $data['id'] ) ) {
			$item_id = (int) $data['id'];
		}
		$ids                    = self::highlighted_ids_for_response();
		$is_highlighted         = $item_id > 0 && in_array( $item_id, $ids, true );
		$data['is_highlighted'] = $is_highlighted;
		if ( ! isset( $data['capabilities'] ) || ! is_array( $data['capabilities'] ) ) {
			$data['capabilities'] = array();
		}
		$can_add                           = self::item_is_highlight_eligible( $item ) && self::terms_allow_highlight( $terms );
		$data['capabilities']['highlight'] = self::user_can_manage_highlights() && ( $is_highlighted || $can_add );
		return $data;
	}

	/**
	 * Return the registry IDs for response decoration, fail-closed to empty.
	 *
	 * The option is read at most once per request; decoration itself performs
	 * no per-item item-table roundtrip.
	 *
	 * @return array<int>
	 */
	public static function highlighted_ids_for_response() {
		$state = self::read_state();
		if ( is_wp_error( $state ) || empty( $state['ids'] ) ) {
			return array();
		}
		return $state['ids'];
	}

	/**
	 * Authorize one explicit manager actor.
	 *
	 * @param mixed $actor_id Explicit WordPress user ID.
	 * @return true|WP_Error
	 */
	private static function authorize_manager( $actor_id ) {
		if ( ! is_int( $actor_id ) || $actor_id <= 0 ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! self::user_can_manage_highlights( $actor_id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to manage highlights.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Validate an explicit partial settings command.
	 *
	 * @param mixed $data Command payload.
	 * @return array{enabled?:bool,mode?:string,limit?:int}|WP_Error
	 */
	private static function normalize_settings_input( $data ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'highlight_settings_invalid', __( 'The highlight settings must be an object.', 'free-library' ), array( 'status' => 400 ) );
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, array( 'enabled', 'mode', 'limit' ), true ) ) {
				return new WP_Error(
					'highlight_settings_unknown_field',
					__( 'The highlight settings contain an unsupported field.', 'free-library' ),
					array(
						'status' => 400,
						'field'  => (string) $key,
					)
				);
			}
		}
		$normalized = array();
		if ( array_key_exists( 'enabled', $data ) ) {
			if ( ! is_bool( $data['enabled'] ) ) {
				return new WP_Error( 'highlight_settings_invalid', __( 'The highlight enabled flag must be a boolean.', 'free-library' ), array( 'status' => 400 ) );
			}
			$normalized['enabled'] = $data['enabled'];
		}
		if ( array_key_exists( 'mode', $data ) ) {
			if ( ! is_string( $data['mode'] ) || ! in_array( $data['mode'], array( 'carousel', 'cards' ), true ) ) {
				return new WP_Error( 'highlight_settings_invalid', __( 'The highlight mode must be carousel or cards.', 'free-library' ), array( 'status' => 400 ) );
			}
			$normalized['mode'] = $data['mode'];
		}
		if ( array_key_exists( 'limit', $data ) ) {
			if ( ! is_int( $data['limit'] ) || $data['limit'] < self::LIMIT_MIN || $data['limit'] > self::LIMIT_MAX ) {
				return new WP_Error( 'highlight_settings_invalid', __( 'The highlight limit must be an integer between 1 and 24.', 'free-library' ), array( 'status' => 400 ) );
			}
			$normalized['limit'] = $data['limit'];
		}
		return $normalized;
	}

	/**
	 * Validate the exact stored state shape, fail-closed on any drift.
	 *
	 * @param mixed $raw Stored option value.
	 * @return array{enabled:bool,mode:string,limit:int,ids:list<int>}|WP_Error
	 */
	private static function normalize_stored_state( $raw ) {
		if ( ! is_array( $raw ) || array( 'enabled', 'mode', 'limit', 'ids' ) !== array_keys( $raw ) ) {
			return self::corrupt_state_error();
		}
		if ( ! is_bool( $raw['enabled'] ) ) {
			return self::corrupt_state_error();
		}
		if ( ! is_string( $raw['mode'] ) || ! in_array( $raw['mode'], array( 'carousel', 'cards' ), true ) ) {
			return self::corrupt_state_error();
		}
		if ( ! is_int( $raw['limit'] ) || $raw['limit'] < self::LIMIT_MIN || $raw['limit'] > self::LIMIT_MAX ) {
			return self::corrupt_state_error();
		}
		if ( ! is_array( $raw['ids'] ) || ! array_is_list( $raw['ids'] ) ) {
			return self::corrupt_state_error();
		}
		$ids = array();
		foreach ( $raw['ids'] as $id ) {
			if ( ! is_int( $id ) || $id <= 0 ) {
				return self::corrupt_state_error();
			}
			if ( ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		if ( count( $ids ) > self::REGISTRY_MAX ) {
			return self::corrupt_state_error();
		}
		return array(
			'enabled' => $raw['enabled'],
			'mode'    => $raw['mode'],
			'limit'   => $raw['limit'],
			'ids'     => $ids,
		);
	}

	/**
	 * Read the current state bypassing the request cache.
	 *
	 * Mutations always evict the WordPress option caches and re-read inside the
	 * lock so a concurrent writer cannot be silently overwritten.
	 *
	 * @param Free_Library_Settings_Lock $owner Original highlights owner.
	 * @return array{state:array{enabled:bool,mode:string,limit:int,ids:list<int>},exists:bool}|WP_Error
	 *
	 * @phpstan-impure
	 */
	private static function read_state_fresh( Free_Library_Settings_Lock $owner ) {
		$evicted = self::evict_option_caches( $owner );
		if ( is_wp_error( $evicted ) ) {
			return $evicted;
		}
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		$raw      = get_option( 'free_library_highlights', false );
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		if ( false === $raw ) {
			return array(
				'state'  => self::default_state(),
				'exists' => false,
			);
		}
		$normalized = self::normalize_stored_state( $raw );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		return array(
			'state'  => $normalized,
			'exists' => true,
		);
	}

	/**
	 * Persist one complete state value with readback verification.
	 *
	 * `update_option` reports false both on failure and on a no-change
	 * write, so success is proven by evicting the option caches and re-reading
	 * the exact value. A lost creation race falls through to an update while
	 * retaining the option as non-autoloaded.
	 *
	 * @param array{enabled:bool,mode:string,limit:int,ids:list<int>} $next Complete next state.
	 * @param Free_Library_Settings_Lock                              $owner Original highlights owner.
	 * @return true|WP_Error
	 *
	 * @phpstan-impure
	 */
	private static function write_state( array $next, Free_Library_Settings_Lock $owner ) {
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		$raw      = get_option( 'free_library_highlights', false );
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		if ( false === $raw && function_exists( 'add_option' ) ) {
			$admitted = self::admit_owner( $owner );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
			add_option( 'free_library_highlights', $next, '', false );
			$admitted = self::admit_owner( $owner );
			if ( is_wp_error( $admitted ) ) {
				return $admitted;
			}
		}
		if ( ! function_exists( 'update_option' ) ) {
			return self::database_error( 'highlight_persist_failed', __( 'The highlight state could not be saved.', 'free-library' ) );
		}
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		update_option( 'free_library_highlights', $next, false );
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		$evicted = self::evict_option_caches( $owner );
		if ( is_wp_error( $evicted ) ) {
			return $evicted;
		}
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		$fresh    = get_option( 'free_library_highlights', false );
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		$check = self::normalize_stored_state( $fresh );
		if ( is_wp_error( $check ) || $check !== $next ) {
			return self::database_error( 'highlight_persist_failed', __( 'The highlight state could not be saved.', 'free-library' ) );
		}
		return true;
	}

	/**
	 * Evict WordPress option caches before a locked fresh read or readback.
	 *
	 * Mutations hold the named lock while calling this helper, so a previous
	 * request-local positive or missing cache entry cannot hide a concurrent
	 * committed registry state. The helper is deliberately a no-op in the
	 * contract hosts that do not provide the WordPress cache API.
	 *
	 * @param Free_Library_Settings_Lock $owner Original highlights owner.
	 * @return true|WP_Error
	 *
	 * @phpstan-impure
	 */
	private static function evict_option_caches( Free_Library_Settings_Lock $owner ) {
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		if ( ! function_exists( 'wp_cache_delete' ) ) {
			return true;
		}
		wp_cache_delete( self::OPTION_NAME, 'options' );
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		wp_cache_delete( 'notoptions', 'options' );
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		wp_cache_delete( 'alloptions', 'options' );
		$admitted = self::admit_owner( $owner );
		if ( is_wp_error( $admitted ) ) {
			return $admitted;
		}
		return true;
	}

	/**
	 * Load one raw item row for add-time eligibility proof.
	 *
	 * This is a write-path read only; public resolution never performs
	 * per-item queries and instead reuses one batched canonical list call.
	 *
	 * @param int $item_id Library item ID.
	 * @return object|null|WP_Error
	 */
	private static function get_item_row( $item_id ) {
		if ( ! class_exists( 'Free_Library_Database' ) ) {
			return self::database_error( 'highlight_read_failed', __( 'The Library item could not be loaded.', 'free-library' ) );
		}
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return self::database_error( 'highlight_read_failed', __( 'The Library item could not be loaded.', 'free-library' ) );
		}
		$table = Free_Library_Database::instance()->get_table_name( 'items' );
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items table identifier is fixed by Free_Library_Database; the item ID remains a prepared value.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $item_id ) );
		} catch ( Throwable $error ) {
			return self::database_error( 'highlight_read_failed', __( 'The Library item could not be loaded.', 'free-library' ) );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return self::database_error( 'highlight_read_failed', __( 'The Library item could not be loaded.', 'free-library' ) );
		}
		// What somebody else keeps private is not there (ADR-0226).
		return Free_Library_Own_Works::is_anothers( $row ) ? null : $row;
	}

	/**
	 * Acquire the fixed registry mutation scope on its original native session.
	 *
	 * @phpstan-impure
	 *
	 * @return Free_Library_Settings_Lock|WP_Error
	 */
	private static function acquire_lock() {
		try {
			$owner = Free_Library_Settings_Lock::acquire_highlights();
		} catch ( Throwable $error ) {
			$owner = 'unavailable';
		}
		if ( $owner instanceof Free_Library_Settings_Lock ) {
			return $owner;
		}
		if ( 'busy' === $owner ) {
			return new WP_Error( 'highlight_lock_conflict', __( 'Another editor is updating highlights. Please retry.', 'free-library' ), array( 'status' => 409 ) );
		}
		return self::database_error( 'highlight_lock_failed', __( 'The highlight registry is temporarily unavailable.', 'free-library' ) );
	}

	/**
	 * Reprove the captured highlights owner before permitting a further effect.
	 *
	 * @phpstan-impure
	 *
	 * @param Free_Library_Settings_Lock $owner Original highlights owner.
	 * @return true|WP_Error
	 */
	private static function admit_owner( Free_Library_Settings_Lock $owner ) {
		if ( $owner->is_highlights_current() ) {
			return true;
		}
		self::reset_request_cache();
		return self::database_error( 'highlight_lock_failed', __( 'The highlight registry is temporarily unavailable.', 'free-library' ) );
	}

	/**
	 * Release only the original registry mutation owner.
	 *
	 * @param Free_Library_Settings_Lock $owner Original highlights owner.
	 * @return void
	 *
	 * @phpstan-impure
	 */
	private static function release_lock( Free_Library_Settings_Lock $owner ) {
		$owner->release();
	}

	/**
	 * Resolve the public selection through one batched canonical list call.
	 *
	 * The display limit is applied after inaccessible candidates are
	 * excluded, so hidden or withdrawn selections never consume visible
	 * slots. An empty registry returns early and never issues an
	 * include-less query that could fetch the entire catalogue. The single
	 * bounded (hard-registry-maximum) roundtrip is intentional: the limit
	 * applies after policy exclusions, so fetching only the first slice
	 * could under-fill when earlier selections are ineligible. Rows are
	 * ordered newest-highlighted-first by reversed registry position.
	 *
	 * @param array<int> $ids Curated registry IDs.
	 * @param int        $limit Display limit.
	 * @param string     $lang Optional requested content language.
	 * @return array<int,array<string,mixed>>
	 */
	private static function resolve_public_items( array $ids, $limit, $lang = '' ) {
		$ids = self::normalize_id_list( $ids );
		if ( empty( $ids ) || ! class_exists( 'Free_Library_Item_Read_Service' ) ) {
			return array();
		}
		$params = array(
			'include'     => $ids,
			'per_page'    => 100,
			'page'        => 1,
			'status'      => 'publish',
			'orderby'     => 'date_created',
			'order'       => 'DESC',
			'count_total' => false,
		);
		if ( '' !== $lang ) {
			$params['lang'] = $lang;
		}
		$result = ( new Free_Library_Item_Read_Service() )->get_items( $params );
		if ( ! is_array( $result ) || ! isset( $result['data'] ) || ! is_array( $result['data'] ) ) {
			self::$public_read_complete = false;
			return array();
		}
		if ( empty( $result['_lms_authority']['cacheable'] ) ) {
			self::$public_read_complete = false;
		}
		$eligible_types = self::get_catalogue_type_eligible_ids( $ids );
		$visible        = array();
		foreach ( $result['data'] as $item ) {
			if ( self::public_item_visible( $item, $eligible_types ) ) {
				$visible[] = $item;
			}
		}
		$visible = self::dedupe_by_id( $visible );
		$visible = self::order_by_registry( $visible, $ids );
		return array_values( array_slice( $visible, 0, max( 1, (int) $limit ) ) );
	}

	/**
	 * Resolve every selected readable item for the edit projection.
	 *
	 * Published, pending, and draft selections are merged from three bounded
	 * batch calls so a manager can review and remove stale or ineligible
	 * entries. Missing selections receive a minimal removable placeholder so
	 * the manager projection represents the complete registry without exposing
	 * private metadata. The hard registry maximum bounds the result. Rows are
	 * ordered newest-highlighted-first by reversed registry position so the
	 * most recently curated selection leads even when its catalogue date is old.
	 *
	 * @param array<int> $ids Curated registry IDs.
	 * @param string     $lang Optional requested content language.
	 * @return array<int,array<string,mixed>>
	 */
	private static function resolve_edit_items( array $ids, $lang = '' ) {
		$ids = self::normalize_id_list( $ids );
		if ( empty( $ids ) || ! class_exists( 'Free_Library_Item_Read_Service' ) ) {
			return array();
		}
		$merged = array();
		foreach ( array( 'publish', 'pending', 'draft' ) as $status ) {
			$params = array(
				'include'     => $ids,
				'per_page'    => 100,
				'page'        => 1,
				'status'      => $status,
				'orderby'     => 'date_created',
				'order'       => 'DESC',
				'count_total' => false,
			);
			if ( '' !== $lang ) {
				$params['lang'] = $lang;
			}
			$result = ( new Free_Library_Item_Read_Service() )->get_items( $params );
			if ( ! is_array( $result ) || ! isset( $result['data'] ) || ! is_array( $result['data'] ) ) {
				continue;
			}
			foreach ( $result['data'] as $item ) {
				if ( is_array( $item ) ) {
					$merged[] = $item;
				}
			}
		}
		$merged      = self::dedupe_by_id( $merged );
		$represented = array();
		foreach ( $merged as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) ) {
				$represented[ (int) $item['id'] ] = true;
			}
		}
		foreach ( $ids as $id ) {
			if ( isset( $represented[ $id ] ) ) {
				continue;
			}
			$merged[] = array(
				'id'                    => $id,
				'title'                 => __( 'Unavailable selection', 'free-library' ),
				'is_highlighted'        => true,
				'highlight_unavailable' => true,
				'capabilities'          => array( 'highlight' => true ),
			);
		}
		$merged = self::order_by_registry( $merged, $ids );
		return array_values( array_slice( $merged, 0, self::REGISTRY_MAX ) );
	}

	/**
	 * Whether one formatted list item may appear in the public projection.
	 *
	 * The canonical list query already enforces actor-scoped access, but an
	 * explicit include bypasses the `parent_id`, `is_unlisted`, and
	 * primary-type catalogue predicates, so those are re-proven here before
	 * display. Catalogue-type eligibility arrives as one batched ID set (a
	 * single `term_relationships`/`terms` query for the whole registry);
	 * items absent from that set are subsidiary or hidden from the catalogue
	 * and never displayed publicly.
	 *
	 * @param mixed      $item Formatted item response.
	 * @param array<int> $eligible_type_ids Batched catalogue-type ID set.
	 * @return bool
	 */
	private static function public_item_visible( $item, array $eligible_type_ids = array() ) {
		if ( ! is_array( $item ) ) {
			return false;
		}
		if ( 'publish' !== (string) ( $item['status'] ?? '' ) ) {
			return false;
		}
		if ( 'public' !== (string) ( $item['visibility'] ?? '' ) ) {
			return false;
		}
		if ( ! empty( $item['is_unlisted'] ) ) {
			return false;
		}
		if ( 0 !== (int) ( $item['parent_id'] ?? 0 ) ) {
			return false;
		}
		$item_id = isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $item_id <= 0 || ! in_array( $item_id, $eligible_type_ids, true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Return the subset of registry IDs carrying a catalogue-visible,
	 * non-subsidiary type and a currently Library-owned raw item, via one
	 * bounded query.
	 *
	 * An explicit `include` bypasses the default discovery type join for
	 * editors and never constrains `is_subsidiary`, so this separate
	 * batched proof closes that gap without per-item queries. Database
	 * failure fails closed to an empty set. The joined item rows are freshly
	 * rechecked with the same raw ownership predicate used by writes, so a
	 * formatted or redacted response cannot make an LMS-owned item public.
	 *
	 * @param array<int> $ids Curated registry IDs.
	 * @return array<int>
	 */
	private static function get_catalogue_type_eligible_ids( array $ids ) {
		$ids = self::normalize_id_list( $ids );
		if ( empty( $ids ) ) {
			return array();
		}
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			self::$public_read_complete = false;
			return array();
		}
		if ( ! class_exists( 'Free_Library_Database' ) ) {
			self::$public_read_complete = false;
			return array();
		}
		try {
			$db_manager   = Free_Library_Database::instance();
			$items_table  = $db_manager->get_table_name( 'items' );
			$terms_table  = $db_manager->get_table_name( 'terms' );
			$rel_table    = $db_manager->get_table_name( 'term_relationships' );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$prepared_ids = array_map( 'intval', $ids );
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each normalized registry ID receives one generated integer placeholder.
			$query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers are fixed by Free_Library_Database; every item ID remains a prepared value.
				"SELECT DISTINCT i.* FROM {$items_table} i INNER JOIN {$rel_table} tr ON i.id = tr.item_id INNER JOIN {$terms_table} t ON tr.term_id = t.term_id WHERE i.id IN ({$placeholders}) AND t.taxonomy = 'type' AND t.show_in_catalogue = 1 AND t.is_subsidiary = 0",
				$prepared_ids
			);
			// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement was fully prepared above; only fixed table identifiers were interpolated.
			$rows = $wpdb->get_results( $query );
		} catch ( Throwable $error ) {
			self::$public_read_complete = false;
			return array();
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			self::$public_read_complete = false;
			return array();
		}
		$eligible = array();
		foreach ( $rows as $row ) {
			$candidate_id = is_object( $row ) && isset( $row->id )
				? (int) $row->id
				: ( is_array( $row ) && isset( $row['id'] ) ? (int) $row['id'] : 0 );
			if (
				$candidate_id > 0
				&& in_array( $candidate_id, $ids, true )
				&& self::item_is_highlight_eligible( $row )
				&& ! in_array( $candidate_id, $eligible, true )
			) {
				$eligible[] = $candidate_id;
			}
		}
		return $eligible;
	}

	/**
	 * Whether one registry ID carries a catalogue-visible, non-subsidiary
	 * primary type (write-path single proof).
	 *
	 * Add-time curation issues exactly one bounded query for the candidate
	 * ID. Decoration and public batching use the cheap in-memory check and
	 * the batched set respectively, so this never runs per list row.
	 *
	 * @param int $item_id Library item ID.
	 * @return bool
	 */
	private static function item_has_catalogue_type( $item_id ) {
		$item_id = (int) $item_id;
		if ( $item_id <= 0 ) {
			return false;
		}
		$eligible = self::get_catalogue_type_eligible_ids( array( $item_id ) );
		return in_array( $item_id, $eligible, true );
	}

	/**
	 * Normalize a candidate ID list without accepting arbitrary values.
	 *
	 * @param mixed $ids Candidate IDs.
	 * @return array<int>
	 */
	private static function normalize_id_list( $ids ) {
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$normalized = array();
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id <= 0 || in_array( $id, $normalized, true ) ) {
				continue;
			}
			$normalized[] = $id;
		}
		return array_slice( $normalized, 0, self::REGISTRY_MAX );
	}

	/**
	 * Remove duplicate formatted rows by ID, preserving first order.
	 *
	 * @param array<mixed> $items Formatted item responses.
	 * @return array<mixed>
	 */
	private static function dedupe_by_id( array $items ) {
		$seen   = array();
		$unique = array();
		foreach ( $items as $item ) {
			$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( $id <= 0 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$unique[]    = $item;
		}
		return $unique;
	}

	/**
	 * Sort formatted rows newest-highlighted-first by reversed registry position.
	 *
	 * The registry appends each newly highlighted ID, so reversing it puts
	 * the most recently curated selection first regardless of catalogue
	 * `date_created`. Rows missing from the registry (which cannot occur
	 * from the batched include queries) sort last by ID for determinism.
	 *
	 * @param array<mixed> $items Formatted item responses.
	 * @param array<int>   $ids Curated registry IDs in stored order.
	 * @return array<mixed>
	 */
	private static function order_by_registry( array $items, array $ids ) {
		$positions = array();
		$position  = 0;
		foreach ( array_reverse( array_values( $ids ) ) as $registry_id ) {
			if ( ! isset( $positions[ $registry_id ] ) ) {
				$positions[ $registry_id ] = $position;
				++$position;
			}
		}
		usort(
			$items,
			static function ( $a, $b ) use ( $positions ) {
				$id_a  = is_array( $a ) && isset( $a['id'] ) ? (int) $a['id'] : 0;
				$id_b  = is_array( $b ) && isset( $b['id'] ) ? (int) $b['id'] : 0;
				$has_a = isset( $positions[ $id_a ] );
				$has_b = isset( $positions[ $id_b ] );
				if ( $has_a && $has_b ) {
					if ( $positions[ $id_a ] === $positions[ $id_b ] ) {
						return 0;
					}
					return $positions[ $id_a ] < $positions[ $id_b ] ? -1 : 1;
				}
				if ( $has_a ) {
					return -1;
				}
				if ( $has_b ) {
					return 1;
				}
				if ( $id_a === $id_b ) {
					return 0;
				}
				return $id_a < $id_b ? -1 : 1;
			}
		);
		return $items;
	}

	/**
	 * Normalize an optional requested content language without accepting
	 * arbitrary values.
	 *
	 * @param mixed $lang Candidate language.
	 * @return string Empty string when absent, otherwise the trimmed tag.
	 */
	private static function normalize_lang( $lang ) {
		if ( ! is_string( $lang ) ) {
			return '';
		}
		$lang = trim( $lang );
		if ( '' === $lang || strlen( $lang ) > 35 || ! preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $lang ) ) {
			return '';
		}
		return $lang;
	}

	/**
	 * Project the public settings shape.
	 *
	 * @param array{enabled:bool,mode:string,limit:int,ids:list<int>} $state Normalized state.
	 * @return array{enabled:bool,mode:string,limit:int}
	 */
	private static function public_settings( array $state ) {
		return array(
			'enabled' => (bool) $state['enabled'],
			'mode'    => (string) $state['mode'],
			'limit'   => (int) $state['limit'],
		);
	}

	/**
	 * Return the default public settings shape.
	 *
	 * @return array{enabled:bool,mode:string,limit:int}
	 */
	private static function default_settings() {
		return array(
			'enabled' => false,
			'mode'    => self::DEFAULT_MODE,
			'limit'   => self::DEFAULT_LIMIT,
		);
	}

	/**
	 * Store the request-local state after a successful read or write.
	 *
	 * @param array{enabled:bool,mode:string,limit:int,ids:list<int>} $state Normalized state.
	 * @return void
	 */
	private static function commit_request_state( array $state ) {
		self::$request_state        = $state;
		self::$request_state_loaded = true;
	}

	/**
	 * Invalidate versioned public caches after a successful mutation.
	 *
	 * Anonymous item-list caches carry highlight flags, so every registry
	 * or settings change bumps the shared version rather than attempting
	 * surgical invalidation. A failed bump is retried at shutdown without
	 * failing the committed highlight write.
	 *
	 * @return bool Whether the shared version acknowledged the bump.
	 */
	private static function invalidate_caches(): bool {
		$bumped = false;
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			try {
				$bumped = false !== free_library_bump_public_cache_version();
			} catch ( Throwable $error ) {
				$bumped = false;
			}
		}
		if ( $bumped ) {
			return true;
		}
		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged after a committed highlight write whose cache bump failed; the write's own answer stands and the invalidation retries below.
			'Free Library highlights: the public cache invalidation was not acknowledged after the committed write; retrying at shutdown.'
		);
		if ( function_exists( 'add_action' ) && function_exists( 'free_library_invalidate_public_cache' ) ) {
			add_action( 'shutdown', 'free_library_invalidate_public_cache', 0 );
		}
		return false;
	}

	/**
	 * Build a corrupt-state error.
	 *
	 * @return WP_Error
	 */
	private static function corrupt_state_error() {
		return new WP_Error( 'highlight_state_invalid', __( 'The highlight state is unavailable.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Build a database error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @return WP_Error
	 */
	private static function database_error( $code, $message ) {
		return new WP_Error( $code, $message, array( 'status' => 500 ) );
	}
}

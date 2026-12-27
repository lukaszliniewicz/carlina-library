<?php
/**
 * Public cache helpers.
 *
 * Anonymous catalogue reads are cached in the WordPress object cache
 * (`free_library_public` group). Without a persistent object cache, such as
 * Redis or Memcached via `wp_using_ext_object_cache()`, WordPress keeps that
 * cache for one request only and every anonymous read pays its full query
 * cost. That is the normal WordPress contract, not a fault; Site Health
 * reports it as a recommendation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'free_library_public_cache_group' ) ) {
	/**
	 * Return the object-cache group for public catalogue results.
	 *
	 * @return string Public cache group.
	 */
	function free_library_public_cache_group() {
		return 'free_library_public';
	}
}

if ( ! function_exists( 'free_library_public_cache_ttl' ) ) {
	/**
	 * Return the filtered public cache lifetime in seconds.
	 *
	 * Return 0 to disable reads and writes without changing code.
	 *
	 * @return int Public cache lifetime in seconds.
	 */
	function free_library_public_cache_ttl() {
		$ttl = 10 * MINUTE_IN_SECONDS;

		/**
		 * Filters the Free Library public cache TTL in seconds.
		 *
		 * @param int $ttl Cache TTL in seconds.
		 */
		return max( 0, (int) apply_filters( 'free_library_public_cache_ttl', $ttl ) );
	}
}

if ( ! function_exists( 'free_library_public_cache_enabled' ) ) {
	/**
	 * Determine whether public catalogue caching is enabled for this request.
	 *
	 * @return bool Whether the current request may use the public cache.
	 */
	function free_library_public_cache_enabled() {
		if ( defined( 'FREE_LIBRARY_DISABLE_PUBLIC_CACHE' ) && FREE_LIBRARY_DISABLE_PUBLIC_CACHE ) {
			return false;
		}

		if ( is_admin() || is_user_logged_in() ) {
			return false;
		}

		// A request with a share link may be answered with what the link alone opens.
		if ( function_exists( 'free_library_request_has_link_token' ) && free_library_request_has_link_token() ) {
			return false;
		}

		return free_library_public_cache_ttl() > 0;
	}
}

if ( ! function_exists( 'free_library_public_cache_site_health_tests' ) ) {
	/**
	 * Register the public-cache recommendation with Site Health.
	 *
	 * @param mixed $tests Registered Site Health tests.
	 * @return mixed Tests including the public-cache recommendation.
	 */
	function free_library_public_cache_site_health_tests( $tests ) {
		if ( ! is_array( $tests ) ) {
			return $tests;
		}
		$tests['direct']['free_library_public_cache'] = array(
			'label' => __( 'Free Library public cache', 'free-library' ),
			'test'  => 'free_library_public_cache_site_health_test',
		);
		return $tests;
	}
}

if ( ! function_exists( 'free_library_public_cache_site_health_test' ) ) {
	/**
	 * Report whether anonymous catalogue reads can be reused across requests.
	 *
	 * @return array<string,mixed> A Site Health direct-test result.
	 */
	function free_library_public_cache_site_health_test() {
		$persistent = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
		return array(
			'label'       => $persistent
				? __( 'Free Library can reuse anonymous catalogue reads', 'free-library' )
				: __( 'Free Library cannot reuse anonymous catalogue reads', 'free-library' ),
			'status'      => $persistent ? 'good' : 'recommended',
			'badge'       => array(
				'label' => __( 'Performance', 'free-library' ),
				'color' => 'orange',
			),
			'description' => '<p>' . esc_html__( 'Free Library caches anonymous catalogue reads in the WordPress object cache. Without a persistent object cache, such as Redis or Memcached, each request starts with an empty cache and pays the full query cost.', 'free-library' ) . '</p>',
			'actions'     => '',
			'test'        => 'free_library_public_cache',
		);
	}
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'site_status_tests', 'free_library_public_cache_site_health_tests' );
}

if ( ! function_exists( 'free_library_get_public_cache_version' ) ) {
	/**
	 * Read the public cache generation, creating its existing cold-start value.
	 *
	 * @return string Current public cache generation.
	 */
	function free_library_get_public_cache_version() {
		$version = get_option( 'free_library_public_cache_version', '' );

		if ( '' === $version ) {
			$version = (string) microtime( true );
			add_option( 'free_library_public_cache_version', $version, '', false );
		}

		return (string) $version;
	}
}

if ( ! function_exists( 'free_library_bump_public_cache_version' ) ) {
	/**
	 * Issue a new public cache generation token.
	 *
	 * @return string|false Opaque token when both persistence acknowledgements succeed, otherwise false.
	 */
	function free_library_bump_public_cache_version() {
		try {
			$version = bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $generation_error ) {
			return false;
		}

		$option_updated = update_option( 'free_library_public_cache_version', $version, false );
		$cache_set      = wp_cache_set( 'last_changed', $version, free_library_public_cache_group() );

		return true === $option_updated && true === $cache_set ? $version : false;
	}
}

if ( ! function_exists( 'free_library_invalidate_public_cache' ) ) {
	/**
	 * Invalidate the public cache while discarding the bump acknowledgement.
	 *
	 * @return void
	 */
	function free_library_invalidate_public_cache(): void {
		free_library_bump_public_cache_version();
	}
}

if ( ! function_exists( 'free_library_invalidate_lms_projection_cache' ) ) {
	/**
	 * Invalidate public catalogue and language caches after an LMS commit.
	 *
	 * @param int $course_id Ignored course identifier.
	 * @param int $revision_id Ignored revision identifier.
	 * @param int $actor_user_id Ignored actor identifier.
	 * @return void
	 */
	function free_library_invalidate_lms_projection_cache( $course_id = 0, $revision_id = 0, $actor_user_id = 0 ): void {
		unset( $course_id, $revision_id, $actor_user_id );
		free_library_invalidate_public_cache();
	}
}

if ( ! function_exists( 'free_library_normalize_public_cache_part' ) ) {
	/**
	 * Normalize one cache-key component recursively without request nonces.
	 *
	 * @param mixed $value Cache-key component to normalize.
	 * @return mixed Normalized cache-key component.
	 */
	function free_library_normalize_public_cache_part( $value ) {
		if ( $value instanceof WP_REST_Request ) {
			$value = $value->get_params();
		}

		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}

		if ( is_array( $value ) ) {
			unset( $value['_locale'], $value['_wpnonce'], $value['nonce'], $value['rest_nonce'] );
			ksort( $value );

			foreach ( $value as $key => $item ) {
				$value[ $key ] = free_library_normalize_public_cache_part( $item );
			}
		}

		return $value;
	}
}

if ( ! function_exists( 'free_library_public_cache_key' ) ) {
	/**
	 * Build a deterministic key for public catalogue data.
	 *
	 * @param string $namespace Cache namespace.
	 * @param mixed  $parts     Data that distinguishes cache variants.
	 * @return string Public cache key.
	 */
	function free_library_public_cache_key( $namespace, $parts = array() ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames -- Preserve PHP 8 named-argument compatibility for this public parameter.
		$key_parts = array(
			'version'   => free_library_get_public_cache_version(),
			'namespace' => sanitize_key( $namespace ),
			'locale'    => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
			'home_url'  => home_url( '/' ),
			'parts'     => free_library_normalize_public_cache_part( $parts ),
		);

		return 'free_library_' . md5( wp_json_encode( $key_parts ) );
	}
}

if ( ! function_exists( 'free_library_public_cache_get' ) ) {
	/**
	 * Read a public cache value, distinguishing a cached null from a miss.
	 *
	 * @param string|int $key Public cache key.
	 * @return mixed Cached value, or false when the key is empty or missing.
	 */
	function free_library_public_cache_get( $key ) {
		if ( '' === $key ) {
			return false;
		}

		$found = false;
		$value = wp_cache_get( $key, free_library_public_cache_group(), false, $found );

		return $found ? $value : false;
	}
}

if ( ! function_exists( 'free_library_public_cache_set' ) ) {
	/**
	 * Store one public cache value using the configured lifetime.
	 *
	 * @param string|int $key   Public cache key.
	 * @param mixed      $value Public cache value.
	 * @param int|null   $ttl   Shorter lifetime in seconds, or null for the configured one.
	 * @return bool Whether WordPress stored the value.
	 */
	function free_library_public_cache_set( $key, $value, $ttl = null ) {
		if ( '' === $key ) {
			return false;
		}

		$configured = free_library_public_cache_ttl();
		$lifetime   = null === $ttl ? $configured : min( $configured, max( 0, (int) $ttl ) );
		// A zero lifetime means the cache is disabled, not that entries never expire.
		if ( $configured < 1 || $lifetime < 1 ) {
			return false;
		}
		return wp_cache_set( $key, $value, free_library_public_cache_group(), $lifetime );
	}
}

if ( ! function_exists( 'free_library_public_content_table_names' ) ) {
	/**
	 * Name the tables whose rows shape what the public catalogue shows.
	 *
	 * Items, their authors, terms, collections, versions and contents, and the
	 * language registry. Reading progress, annotations, comments, sharing and
	 * job tables are absent on purpose: writing them changes nothing a visitor
	 * reads from the catalogue, and a member's own reading must not discard
	 * everyone's cached reads.
	 *
	 * @return list<string> Prefixed table names.
	 */
	function free_library_public_content_table_names(): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! is_string( $wpdb->prefix ?? null ) ) {
			return array();
		}
		$names = array();
		foreach ( array( 'free_library_items', 'free_library_item_author_relationships', 'free_library_authors', 'free_library_author_aliases', 'free_library_author_identifiers', 'free_library_author_addresses', 'free_library_terms', 'free_library_term_relationships', 'free_library_collections', 'free_library_collection_relationships', 'free_library_item_versions', 'free_library_version_tocs', 'free_library_version_toc_authors', 'free_library_version_toc_entries', 'free_library_version_toc_contributions', 'free_library_item_localizations', 'free_library_item_relations', 'free_library_lms_projection_revisions' ) as $suffix ) {
			$names[] = $wpdb->prefix . $suffix;
		}
		// The shared language registry keeps its compatibility name; read it
		// through the map when the canonical database class is loaded.
		$languages = class_exists( 'Free_Library_Database' )
			? Free_Library_Database::instance()->get_table_name( 'content_languages' )
			: $wpdb->prefix . 'iarf_content_languages';
		if ( is_string( $languages ) && '' !== $languages ) {
			$names[] = $languages;
		}
		return $names;
	}
}

if ( ! function_exists( 'free_library_public_content_write_state' ) ) {
	/**
	 * Shared state of the public cache generation watch.
	 *
	 * @return array{depth:int,pending:bool,advance_after_end:bool,advance_due:bool,last_advance:int,shutdown_scheduled:bool,start_pending:bool}
	 */
	function &free_library_public_content_write_state() {
		static $state = array(
			'depth'              => 0,
			'pending'            => false,
			'advance_after_end'  => false,
			'advance_due'        => false,
			'last_advance'       => 0,
			'shutdown_scheduled' => false,
			'start_pending'      => false,
		);
		return $state;
	}
}

if ( ! function_exists( 'free_library_public_content_write_watch_schedule_shutdown' ) ) {
	/**
	 * Register the shutdown advance once per request.
	 *
	 * @param array<string,mixed> $state Write-watch state, updated in place.
	 */
	function free_library_public_content_write_watch_schedule_shutdown( array &$state ): void {
		if ( ! empty( $state['shutdown_scheduled'] ) ) {
			return;
		}
		$state['shutdown_scheduled'] = true;
		add_action( 'shutdown', 'free_library_public_content_write_watch_shutdown', 0 );
	}
}

if ( ! function_exists( 'free_library_public_content_write_transaction_is_idle' ) ) {
	/**
	 * Prove the database session has no open transaction, when the probe exists.
	 *
	 * @return bool Whether the session is known to be idle.
	 */
	function free_library_public_content_write_transaction_is_idle(): bool {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! class_exists( 'Free_Library_Transaction_State' ) ) {
			return false;
		}
		try {
			return false === Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			return false;
		}
	}
}

if ( ! function_exists( 'free_library_public_content_write_watch_shutdown' ) ) {
	/**
	 * Advance the public cache generation for a watched write at request end.
	 *
	 * A transaction still open here rolls back with the connection, so its
	 * uncommitted writes must not move the generation. A depth left behind by
	 * a failed START TRANSACTION whose caller cleared the error is not an open
	 * transaction: the session probe resets it, and its writes (which ran in
	 * autocommit) are advanced here instead of waiting for the cache TTL.
	 *
	 * @return void
	 */
	function free_library_public_content_write_watch_shutdown(): void {
		$state = &free_library_public_content_write_state();
		if ( $state['depth'] > 0 && free_library_public_content_write_transaction_is_idle() ) {
			$state['depth']         = 0;
			$state['start_pending'] = false;
			if ( $state['pending'] ) {
				$state['advance_due'] = true;
			}
			$state['pending'] = false;
		}
		if ( $state['depth'] > 0 || ! $state['advance_due'] ) {
			return;
		}
		$state['advance_due'] = false;
		free_library_invalidate_public_cache();
	}
}

if ( ! function_exists( 'free_library_public_content_write_watch' ) ) {
	/**
	 * Advance the public cache generation when a statement writes catalogue content.
	 *
	 * Hooked on `query`, so any path that changes an item, term, collection,
	 * author, version or localization moves the generation, including paths no
	 * explicit bump covers. The first such write in a request advances it at
	 * once (and again five seconds later in a long-running process); a further
	 * advance at shutdown discards anything another request cached between that
	 * write and its commit. A write inside an open transaction advances nothing
	 * until the transaction commits: the advance would otherwise hold the
	 * generation row lock for the whole transaction and could deadlock with
	 * another catalogue writer. A rolled-back transaction advances nothing.
	 * The statement is never altered.
	 *
	 * @param mixed $query SQL statement about to run.
	 * @return mixed The statement, unchanged.
	 */
	function free_library_public_content_write_watch( $query ) {
		if ( ! is_string( $query ) ) {
			return $query;
		}
		$state     = &free_library_public_content_write_state();
		$statement = ltrim( $query );

		// The increment for START TRANSACTION happens before it runs. If the
		// driver reports an error on the next statement, the transaction never
		// opened: undo the increment so later autocommit writes still advance.
		if ( $state['start_pending'] ) {
			$state['start_pending'] = false;
			global $wpdb;
			if ( isset( $wpdb ) && is_object( $wpdb ) && '' !== (string) ( $wpdb->last_error ?? '' ) ) {
				$state['depth'] = max( 0, $state['depth'] - 1 );
			}
		}

		// A committed transaction advances the generation before the next statement.
		if ( $state['advance_after_end'] && 0 === $state['depth'] ) {
			$state['advance_after_end'] = false;
			$state['last_advance']      = time();
			free_library_invalidate_public_cache();
		}

		if ( 1 === preg_match( '/^(?:START\s+TRANSACTION|BEGIN)\b/i', $statement ) ) {
			++$state['depth'];
			$state['start_pending'] = true;
			return $query;
		}
		if ( 1 === preg_match( '/^(?:COMMIT|END)\b/i', $statement ) ) {
			$committed_pending = $state['pending'];
			$state['depth']    = max( 0, $state['depth'] - 1 );
			if ( 0 === $state['depth'] ) {
				$state['pending']           = false;
				$state['advance_after_end'] = $committed_pending;
				if ( $committed_pending ) {
					$state['advance_due'] = true;
					free_library_public_content_write_watch_schedule_shutdown( $state );
				}
			}
			return $query;
		}
		if ( 1 === preg_match( '/^ROLLBACK\b/i', $statement ) && 1 !== preg_match( '/^ROLLBACK\s+TO\b/i', $statement ) ) {
			$state['depth'] = max( 0, $state['depth'] - 1 );
			if ( 0 === $state['depth'] ) {
				$state['pending']           = false;
				$state['advance_after_end'] = false;
			}
			return $query;
		}

		if ( 1 !== preg_match( '/^\s*(?:INSERT|REPLACE|UPDATE|DELETE|TRUNCATE)\b/i', $query ) ) {
			return $query;
		}
		$tables = free_library_public_content_table_names();
		if ( ! $tables ) {
			return $query;
		}
		$pattern = '/(?<![A-Za-z0-9_$])`?(?:' . implode( '|', array_map( 'preg_quote', $tables ) ) . ')`?(?![A-Za-z0-9_$])/';
		if ( 1 !== preg_match( $pattern, $query ) ) {
			return $query;
		}

		if ( $state['depth'] > 0 ) {
			$state['pending'] = true;
			// The shutdown probe needs a chance to run in case this START
			// never opened a transaction and its error was cleared.
			free_library_public_content_write_watch_schedule_shutdown( $state );
			return $query;
		}

		// The first write advances at once and schedules the shutdown advance; in a
		// long-running process (an import, a worker) a write at least five seconds
		// after the last advance moves it again, so readers do not wait for the end.
		$state['advance_due'] = true;
		free_library_public_content_write_watch_schedule_shutdown( $state );
		$now = time();
		if ( $now - $state['last_advance'] >= 5 ) {
			$state['last_advance'] = $now;
			free_library_invalidate_public_cache();
		}
		return $query;
	}
}

if ( ! function_exists( 'free_library_public_read_cache_ttl' ) ) {
	/**
	 * Return the lifetime of a cached anonymous catalogue read in seconds.
	 *
	 * The content generation discards an entry the moment catalogue content
	 * changes, so the lifetime only bounds how long an entry may idle. A
	 * payload that carries expiring display URLs is cut shorter, see
	 * free_library_public_read_cache_put().
	 *
	 * @return int Seconds; 0 turns the cache off.
	 */
	function free_library_public_read_cache_ttl() {
		/**
		 * Filters the Free Library anonymous read-cache lifetime in seconds.
		 *
		 * @param int $ttl Lifetime in seconds.
		 */
		return max( 0, (int) apply_filters( 'free_library_public_read_cache_ttl', HOUR_IN_SECONDS ) );
	}
}

if ( ! function_exists( 'free_library_public_read_cache_key' ) ) {
	/**
	 * Build the key of one cached anonymous read.
	 *
	 * The key holds the content generation, the request language parameters
	 * the caller passes in $parts, the site and the LMS readiness signature:
	 * a readiness change opens a new key before it can bypass a fresh
	 * authorization decision.
	 *
	 * Unlike free_library_public_cache_key() it does not hold the interface
	 * locale or the home address. These reads (facets, highlights, taxonomy
	 * terms) carry content and counts only, never interface text, and the
	 * browser's own request and the page preload must share an entry: on a
	 * language-prefixed page the page runs in the visitor's interface language
	 * while the browser's REST read runs in the site's. Payloads cached under
	 * this key must therefore carry no interface-locale text (no __() strings,
	 * type or language names, or formatted dates). If one ever does, put the
	 * locale back into the key (as free_library_public_cache_key() does) or use
	 * that function instead.
	 *
	 * @param string $namespace Read name.
	 * @param mixed  $parts     Everything that distinguishes the result, including `lang`.
	 * @return string Cache key.
	 */
	function free_library_public_read_cache_key( $namespace, $parts = array() ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames -- Same public parameter name as free_library_public_cache_key().
		$key_parts = array(
			'version'   => free_library_get_public_cache_version(),
			'namespace' => sanitize_key( $namespace ),
			'blog'      => function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0,
			'parts'     => free_library_normalize_public_cache_part( $parts ),
			'lms'       => class_exists( 'Free_Library_LMS_Adapter' ) ? Free_Library_LMS_Adapter::cache_signature() : '',
		);

		return 'free_library_read_' . md5( (string) wp_json_encode( $key_parts ) );
	}
}

if ( ! function_exists( 'free_library_public_offered_language_codes' ) ) {
	/**
	 * Name the content-language codes the site offers, read once per request.
	 *
	 * The registry probes its table on every call, so the cacheability checks of
	 * the facets and highlights reads share one answer.
	 *
	 * @return list<string> Language codes.
	 */
	function free_library_public_offered_language_codes() {
		static $codes = null;
		if ( null === $codes ) {
			$codes = function_exists( 'free_library_get_languages' ) ? array_map( 'strval', array_keys( free_library_get_languages() ) ) : array();
		}
		return $codes;
	}
}

if ( ! function_exists( 'free_library_public_known_term_slug' ) ) {
	/**
	 * Say whether a catalogue taxonomy has a term with this slug, read once per request.
	 *
	 * @param string $taxonomy Taxonomy name (`type` or `content_category`).
	 * @param string $slug     Term slug.
	 * @return bool Whether the term exists.
	 */
	function free_library_public_known_term_slug( $taxonomy, $slug ) {
		static $known = array();
		if ( ! in_array( $taxonomy, array( 'type', 'content_category' ), true ) || '' === $slug ) {
			return false;
		}
		$memo = $taxonomy . ':' . $slug;
		if ( ! isset( $known[ $memo ] ) ) {
			global $wpdb;
			$found = false;
			if ( isset( $wpdb ) && is_object( $wpdb ) && class_exists( 'Free_Library_Database' ) ) {
				$table = Free_Library_Database::instance()->get_table_name( 'terms' );
				$id    = $wpdb->get_var( $wpdb->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s LIMIT 1', $table, $taxonomy, $slug ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence probe of one indexed row; the answer is memoised for the request.
				$found = is_string( $id ) && '' !== $id;
			}
			$known[ $memo ] = $found;
		}
		return $known[ $memo ];
	}
}

if ( ! function_exists( 'free_library_public_read_cache_params' ) ) {
	/**
	 * Reduce request parameters to what decides a cached read's answer.
	 *
	 * The browser's reads carry transport-only parameters (`_locale=user`, a nonce)
	 * and give every scalar as a string, while the page preload asks internally
	 * with typed values. Without this the two never share a cache entry.
	 *
	 * @param mixed $params Request parameters.
	 * @return array<array-key,mixed> Sorted parameters with scalars as strings.
	 */
	function free_library_public_read_cache_params( $params ) {
		if ( ! is_array( $params ) ) {
			return array();
		}
		unset( $params['_locale'], $params['_wpnonce'], $params['_'] );
		ksort( $params );
		foreach ( $params as $name => $value ) {
			if ( is_array( $value ) ) {
				$params[ $name ] = free_library_public_read_cache_params( $value );
			} elseif ( is_bool( $value ) ) {
				// A route schema hands flags over as booleans (LIB-R-302); key them
				// as the browser sends them, not as PHP's '' and '1'.
				$params[ $name ] = $value ? '1' : '0';
			} elseif ( is_scalar( $value ) ) {
				$params[ $name ] = (string) $value;
			}
		}
		return $params;
	}
}

if ( ! function_exists( 'free_library_public_read_cache_only' ) ) {
	/**
	 * Read or set the "cached answers only" latch of this process.
	 *
	 * While set, a cached read that misses answers 404 `free_library_cache_cold`
	 * at once instead of computing. The page preload sets it so a cold cache
	 * never delays the first byte; the visitor's own request then fills it.
	 * It is process-local and cannot be set from a request.
	 *
	 * @param bool|null $set New state, or null to read it.
	 * @return bool Current state.
	 */
	function free_library_public_read_cache_only( $set = null ) {
		static $only = false;
		if ( is_bool( $set ) ) {
			$only = $set;
		}
		return $only;
	}
}

if ( ! function_exists( 'free_library_public_read_cache_cold' ) ) {
	/**
	 * The answer a cached-only read gives on a miss.
	 *
	 * @return WP_Error Refusal that no caller shows a visitor.
	 */
	function free_library_public_read_cache_cold() {
		return new WP_Error( 'free_library_cache_cold', 'No cached answer.', array( 'status' => 404 ) );
	}
}

if ( ! function_exists( 'free_library_public_read_cache_get' ) ) {
	/**
	 * Read one cached anonymous catalogue payload.
	 *
	 * @param string $key Key from free_library_public_read_cache_key().
	 * @return mixed Payload, or null when absent, expired or the cache is off for this request.
	 */
	function free_library_public_read_cache_get( $key ) {
		if ( ! free_library_public_cache_enabled() || free_library_public_read_cache_ttl() < 1 ) {
			return null;
		}
		$entry = free_library_public_cache_get( $key );
		if ( ! is_array( $entry ) || ! array_key_exists( 'payload', $entry ) || ! isset( $entry['expires_at'] ) || ! is_int( $entry['expires_at'] ) || $entry['expires_at'] <= time() ) {
			return null;
		}
		return $entry['payload'];
	}
}

if ( ! function_exists( 'free_library_public_read_cache_put' ) ) {
	/**
	 * Store one anonymous catalogue payload.
	 *
	 * A payload carrying capability-signed display URLs is stored only until
	 * shortly before the earliest of them expires, and not at all when that
	 * leaves under a minute.
	 *
	 * @param string $key     Key from free_library_public_read_cache_key().
	 * @param mixed  $payload Payload to keep.
	 * @return bool Whether the payload was stored.
	 */
	function free_library_public_read_cache_put( $key, $payload ) {
		if ( ! free_library_public_cache_enabled() || '' === $key ) {
			return false;
		}
		$now        = time();
		$ttl        = free_library_public_read_cache_ttl();
		$expires_at = $now + $ttl;
		if ( class_exists( 'Free_Library_Catalogue_Seed_Service' ) ) {
			// Keep it only while its display links will still have two minutes
			// left when it is served last (the seed margin of 30 s plus 90 s).
			$signed     = Free_Library_Catalogue_Seed_Service::signed_display_state( $payload )['signed'];
			$expires_at = min( $expires_at, Free_Library_Catalogue_Seed_Service::fresh_until( $payload, $now, $ttl ) - ( $signed ? 90 : 0 ) );
		}
		if ( $expires_at - $now < 60 ) {
			return false;
		}
		return wp_cache_set(
			$key,
			array(
				'expires_at' => $expires_at,
				'payload'    => $payload,
			),
			free_library_public_cache_group(),
			$expires_at - $now
		);
	}
}

if ( ! function_exists( 'free_library_lms_public_cache_result_is_current' ) ) {
	/**
	 * Validate the internal LMS authority envelope on a public item-list cache.
	 *
	 * Entries created before this contract are rejected. Standalone-only
	 * results avoid optional integration discovery; results whose totals or
	 * rows were influenced by an LMS-owned candidate must still match the
	 * authority readiness signature for this request.
	 *
	 * @param mixed $result Cached item-service result.
	 * @return bool Whether the cached authority envelope is current.
	 */
	function free_library_lms_public_cache_result_is_current( $result ) {
		if ( ! is_array( $result ) || ! isset( $result['_lms_authority'] ) || ! is_array( $result['_lms_authority'] ) ) {
			return false;
		}

		$authority = $result['_lms_authority'];
		if ( 1 !== ( $authority['schema_version'] ?? null ) || empty( $authority['cacheable'] ) ) {
			return false;
		}
		if ( empty( $authority['has_owned_candidates'] ) ) {
			return true;
		}

		$stored = $authority['cache_signature'] ?? '';
		return is_string( $stored )
			&& '' !== $stored
			&& hash_equals( $stored, Free_Library_LMS_Adapter::cache_signature() );
	}
}

if ( ! function_exists( 'free_library_public_items_cache_params_are_safe' ) ) {
	/**
	 * Decide whether request parameters are safe for a public item-list cache.
	 *
	 * @param mixed $params Item-list request parameters.
	 * @return bool Whether the parameters represent a public cacheable request.
	 */
	function free_library_public_items_cache_params_are_safe( $params ) {
		$params = is_array( $params ) ? $params : array();

		foreach ( array( 'share_token', 'collection_share_token' ) as $private_key ) {
			if ( ! empty( $params[ $private_key ] ) ) {
				return false;
			}
		}

		if ( isset( $params['context'] ) && 'edit' === sanitize_key( (string) $params['context'] ) ) {
			return false;
		}

		if ( isset( $params['status'] ) && 'publish' !== sanitize_key( (string) $params['status'] ) ) {
			return false;
		}

		return true;
	}
}

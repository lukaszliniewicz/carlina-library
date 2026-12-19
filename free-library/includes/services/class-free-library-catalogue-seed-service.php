<?php
/**
 * Catalogue seed service for the anonymous React catalogue render.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-catalogue-card-projection.php';

/**
 * Read one anonymous catalogue page for the initial React render.
 *
 * A fresh matching seed reuses the canonical REST payload, trimmed to what the
 * catalogue's cards read (Free_Library_Catalogue_Card_Projection). Reads require the
 * current anonymous principal and public visibility; invalid results, REST-
 * dispatch failures and a principal change keep the neutral null result. This
 * request-local payload is never an authorization grant.
 *
 * Freshness ends at the earliest signed display-URL expiry minus its margin,
 * or the unsigned TTL. Invalid capability tokens expire immediately. The
 * client declines stale cached seeds and uses its ordinary read path. Existing
 * REST caching and the SEO query remain separately owned.
 */
final class Free_Library_Catalogue_Seed_Service {
	const FRESH_MARGIN       = 30;
	const UNSIGNED_FRESH_TTL = 3600;

	/**
	 * Prevent direct construction.
	 */
	private function __construct() {}

	/**
	 * Collect capability expiries from every URL in an item, including nested assets and srcsets.
	 *
	 * @param mixed $item REST item payload.
	 * @return array{expiries:array<int,int>,signed:bool}
	 */
	public static function signed_display_state( $item ) {
		$expiries = array();
		$signed   = false;
		if ( is_array( $item ) ) {
			// Cover srcsets and downloadable assets may have independent expiries.
			foreach ( $item as $value ) {
				$state    = self::signed_display_state( $value );
				$signed   = $signed || $state['signed'];
				$expiries = array_merge( $expiries, $state['expiries'] );
			}
		} elseif ( is_string( $item ) && false !== strpos( $item, 'media_cap=' ) ) {
			$signed = true;
			preg_match_all( '/[?&]media_cap=[^\s,"<>&]+/', $item, $matches );
			if ( empty( $matches[0] ) ) {
				$expiries[] = 0;
			}
			foreach ( $matches[0] as $url ) {
				// Keep zero: any malformed token invalidates the entire seed,
				// even when another URL has a valid, later expiry.
				$expiries[] = self::capability_expiry( $url );
			}
		}
		return array(
			'expiries' => $expiries,
			'signed'   => $signed,
		);
	}

	/**
	 * Say until when a payload's display URLs stay usable.
	 *
	 * Unsigned payloads are fresh for `$ttl`. A payload with expiring
	 * capability URLs is fresh until the earliest expiry minus a margin, and
	 * not at all when a token is malformed.
	 *
	 * @param mixed $data Item payload or list of payloads.
	 * @param int   $now  Current time.
	 * @param int   $ttl  Lifetime of an unsigned payload.
	 * @return int Unix time until which the payload may be reused.
	 */
	public static function fresh_until( $data, int $now, int $ttl = self::UNSIGNED_FRESH_TTL ): int {
		$state = self::signed_display_state( $data );
		if ( ! $state['signed'] ) {
			return $now + $ttl;
		}
		$expiries = $state['expiries'];
		return $expiries && min( $expiries ) > 0
			? min( $now + $ttl, min( $expiries ) - self::FRESH_MARGIN )
			: $now;
	}

	/**
	 * Read the `exp` claim from a `media_cap` token embedded in a URL.
	 *
	 * Returns 0 when the token is missing or unparsable, which callers treat
	 * as immediately stale rather than guessing a lifetime.
	 *
	 * @param mixed $url Display URL admitted by the string check.
	 * @return int
	 */
	private static function capability_expiry( $url ) {
		if ( ! is_string( $url ) || 1 !== preg_match( '/[?&]media_cap=([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)/', $url, $matches ) ) {
			return 0;
		}
		$payload   = $matches[1];
		$remainder = strlen( $payload ) % 4;
		if ( $remainder ) {
			$payload .= str_repeat( '=', 4 - $remainder );
		}
		$json = base64_decode( strtr( $payload, '-_', '+/' ), true );
		if ( ! is_string( $json ) ) {
			return 0;
		}
		$claims = json_decode( $json, true );
		if ( ! is_array( $claims ) || ! isset( $claims['exp'] ) || ! is_int( $claims['exp'] ) ) {
			return 0;
		}
		$exp = (int) $claims['exp'];
		return $exp > 0 ? $exp : 0;
	}

	/**
	 * Recheck the current principal after pluggable REST callbacks.
	 *
	 * @return bool Whether the current principal is anonymous.
	 * @phpstan-impure
	 */
	private static function anonymous_principal(): bool {
		return 0 === (int) get_current_user_id();
	}

	/**
	 * Read what the object cache already holds for the catalogue's first view.
	 *
	 * The facets and the public highlights of one language, answered from the
	 * anonymous read cache only: a cold cache returns nothing for them, so the
	 * page never waits on a computation the visitor's own browser will make
	 * and cache for the next visit. The same routes serve both, so a preload
	 * is exactly what the browser would have been sent.
	 *
	 * @param string $lang Content language, or '' when localization is off.
	 * @return array{facets?:array<string,mixed>,highlights?:array{data:array<string,mixed>,fresh_until:int}}
	 */
	public static function read_preloads( string $lang ): array {
		$reads    = self::preload_reads( $lang );
		$preloads = array();
		$facets   = self::route_data( $reads['facets'][0], $reads['facets'][1], true );
		if ( null !== $facets ) {
			$preloads['facets'] = $facets;
		}
		$highlights = self::route_data( $reads['highlights'][0], $reads['highlights'][1], true );
		if ( null !== $highlights ) {
			if ( isset( $highlights['items'] ) && is_array( $highlights['items'] ) ) {
				// The strip renders the catalogue's own cards.
				$highlights['items'] = Free_Library_Catalogue_Card_Projection::items( $highlights['items'] );
			}
			$preloads['highlights'] = array(
				'data'        => $highlights,
				'fresh_until' => self::fresh_until( $highlights, time() ),
			);
		}
		return $preloads;
	}

	/**
	 * Fill the read cache with what the catalogue's first view preloads.
	 *
	 * The same anonymous reads as `read_preloads()`, allowed to compute and
	 * store on a cold cache, each then checked with a cached-only read, which
	 * is exactly what the next page render will make. Run after a deploy:
	 * Cloudflare keeps a signed-out Library page for ten minutes, and a page
	 * rendered on a cold cache carries no preloads for all that time.
	 *
	 * @param array<int,string> $langs Seed languages ('' when localization is off).
	 * @return array<int,array{lang:string,read:string,ready:bool}> One row per read; empty when nothing applies.
	 */
	public static function warm_preloads( array $langs ): array {
		$results = array();
		if ( ! self::anonymous_principal() || 'public' !== (string) get_option( 'free_library_catalogue_visibility', 'public' ) ) {
			return $results;
		}
		foreach ( $langs as $lang ) {
			foreach ( self::preload_reads( (string) $lang ) as $name => $read ) {
				if ( null === self::route_data( $read[0], $read[1], true ) ) {
					self::route_data( $read[0], $read[1], false );
				}
				$results[] = array(
					'lang'  => (string) $lang,
					'read'  => $name,
					'ready' => null !== self::route_data( $read[0], $read[1], true ),
				);
			}
		}
		return $results;
	}

	/**
	 * Name the languages a catalogue page can be seeded in.
	 *
	 * Every offered language when localization is on (the client starts in
	 * one of them), otherwise the single unlabelled catalogue.
	 *
	 * @return array<int,string>
	 */
	public static function seed_languages(): array {
		if ( ! function_exists( 'free_library_localization_feature_enabled' ) || ! free_library_localization_feature_enabled() ) {
			return array( '' );
		}
		return function_exists( 'free_library_get_languages' ) ? array_map( 'strval', array_keys( free_library_get_languages() ) ) : array();
	}

	/**
	 * The reads a first catalogue page preloads, by name: route and query.
	 *
	 * @param string $lang Seed language, or ''.
	 * @return array{facets:array{0:string,1:array<string,mixed>},highlights:array{0:string,1:array<string,mixed>}}
	 */
	private static function preload_reads( string $lang ): array {
		$facets = array( 'is_recommendation' => 0 );
		if ( '' !== $lang ) {
			$facets['lang'] = $lang;
		}
		return array(
			'facets'     => array( '/free-library/v1/items/facets', $facets ),
			'highlights' => array( '/free-library/v1/highlights', '' !== $lang ? array( 'lang' => $lang ) : array() ),
		);
	}

	/**
	 * Dispatch one anonymous read, optionally answered from the cache only.
	 *
	 * @param string              $route      REST route.
	 * @param array<string,mixed> $params     Query parameters.
	 * @param bool                $cache_only Whether a cold cache must refuse instead of computing.
	 * @return array<string,mixed>|null Response data, or null on a miss or any refusal.
	 */
	private static function route_data( string $route, array $params, bool $cache_only ): ?array {
		if ( ! self::anonymous_principal() || ! function_exists( 'free_library_public_read_cache_only' ) ) {
			return null;
		}
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		if ( $cache_only ) {
			free_library_public_read_cache_only( true );
		}
		try {
			/**
			 * Keep the dispatcher result mixed until its guards admit it.
			 *
			 * @var mixed $response Raw result from the pluggable REST dispatcher, admitted below.
			 */
			$response = rest_do_request( $request );
		} catch ( Throwable $e ) {
			unset( $e );
			return null;
		} finally {
			if ( $cache_only ) {
				free_library_public_read_cache_only( false );
			}
		}
		if ( ! self::anonymous_principal() || ! $response instanceof WP_REST_Response || 200 !== (int) $response->get_status() ) {
			return null;
		}
		$data = $response->get_data();
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Read one anonymous page of the public catalogue for the initial render.
	 *
	 * @param int   $page        Catalogue page number (1-based).
	 * @param mixed $lang        Requested content language tag, or '' when localization is off.
	 * @param bool  $equivalents Whether items carry their prefixed equivalents, as a prefixed listing's own reads do.
	 * @return array{seed_version:int,items:array<int,mixed>,total:int,pages:int,page:int,lang:string,fresh_until:int}|null
	 */
	public static function read( $page, $lang = '', bool $equivalents = false ) {
		$page = max( 1, (int) $page );
		$lang = is_string( $lang ) ? $lang : '';
		if ( ! self::anonymous_principal() ) {
			return null;
		}
		if ( 'public' !== (string) get_option( 'free_library_catalogue_visibility', 'public' ) ) {
			return null;
		}

		$params = array(
			'page'              => $page,
			'per_page'          => 10,
			'hierarchy'         => 'omit',
			'orderby'           => 'date_created',
			'order'             => 'desc',
			'is_recommendation' => 0,
		);
		if ( '' !== $lang ) {
			$params['lang'] = $lang;
			if ( $equivalents ) {
				$params['equivalents'] = 1;
			}
		}

		$request = new WP_REST_Request( 'GET', '/free-library/v1/items' );
		$request->set_query_params( $params );
		try {
			/**
			 * Keep the dispatcher result mixed until its guards admit it.
			 *
			 * @var mixed $response Raw result from the pluggable REST dispatcher, admitted below.
			 */
			$response = rest_do_request( $request );
		} catch ( Throwable $e ) {
			unset( $e );
			return null;
		}

		if ( ! self::anonymous_principal() ) {
			return null;
		}
		if ( is_wp_error( $response ) ) {
			return null;
		}
		if ( ! $response instanceof WP_REST_Response || 200 !== (int) $response->get_status() ) {
			return null;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return null;
		}
		// Only what the cards read is printed; freshness follows the links that remain.
		$items       = array_values( Free_Library_Catalogue_Card_Projection::items( $data ) );
		$now         = time();
		$fresh_until = self::fresh_until( $items, $now );
		/**
		 * Keep headers mixed until validated as an array.
		 *
		 * @var mixed $headers Raw headers from a pluggable WordPress response.
		 */
		$headers = $response->get_headers();
		if ( ! is_array( $headers ) ) {
			$headers = array();
		}
		return array(
			'seed_version' => 2,
			'items'        => $items,
			'total'        => isset( $headers['X-WP-Total'] ) ? max( 0, (int) $headers['X-WP-Total'] ) : count( $data ),
			'pages'        => isset( $headers['X-WP-TotalPages'] ) ? max( 1, (int) $headers['X-WP-TotalPages'] ) : 1,
			'page'         => $page,
			'lang'         => $lang,
			'fresh_until'  => $fresh_until,
		);
	}
}

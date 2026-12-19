<?php
/**
 * Anonymous collection previews through the canonical REST read boundary.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-collection-preview.php';

/** Read-only anonymous public projection for bounded collection previews. */
final class Free_Library_Collection_Preview_Read_Service {
	/**
	 * Read a minimal public collection preview through canonical REST routes.
	 *
	 * @param int                                                $collection_id Collection to read.
	 * @param array{limit:int|null,item_ids:array<int,int>|null} $selection     Bounded item selection.
	 * @return array{title:string,description:string,permalink:string,items:array<int,array{id:int,title:string,permalink:string}>}|null
	 */
	public static function read( int $collection_id, array $selection ): ?array {
		$cache_key = self::preview_cache_key( $collection_id, $selection );
		if ( '' !== $cache_key ) {
			$cached = free_library_public_read_cache_get( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$projection = self::read_uncached( $collection_id, $selection );
		if ( is_array( $projection ) && '' !== $cache_key ) {
			free_library_public_read_cache_put( $cache_key, $projection );
		}
		return $projection;
	}

	/**
	 * Build one cache key for an anonymous public preview.
	 *
	 * @param int                                                $collection_id Collection identity.
	 * @param array{limit:int|null,item_ids:array<int,int>|null} $selection     Bounded item selection.
	 * @return string Cache key, or empty when anonymous read caching is unavailable.
	 */
	private static function preview_cache_key( int $collection_id, array $selection ): string {
		if (
			! self::anonymous_principal()
			|| ! function_exists( 'free_library_public_cache_enabled' )
			|| ! function_exists( 'free_library_public_read_cache_key' )
			|| ! function_exists( 'free_library_public_read_cache_get' )
			|| ! function_exists( 'free_library_public_read_cache_put' )
			|| ! free_library_public_cache_enabled()
		) {
			return '';
		}
		return free_library_public_read_cache_key(
			'collection_preview_v1',
			array(
				'collection_id' => $collection_id,
				'selection'     => $selection,
			)
		);
	}

	/**
	 * Read one preview through the canonical REST boundary without caching.
	 *
	 * @param int                                                $collection_id Collection to read.
	 * @param array{limit:int|null,item_ids:array<int,int>|null} $selection     Bounded item selection.
	 * @return array{title:string,description:string,permalink:string,items:array<int,array{id:int,title:string,permalink:string}>}|null
	 */
	private static function read_uncached( int $collection_id, array $selection ): ?array {
		try {
			if ( $collection_id < 1 || ! self::anonymous_principal() || 'public' !== get_option( 'free_library_catalogue_visibility', 'public' ) ) {
				return null;
			}
			if ( ! self::valid_selection( $selection ) ) {
				return null;
			}

			$collection_request  = new WP_REST_Request( 'GET', '/free-library/v1/collections/' . $collection_id );
			$collection_response = rest_do_request( $collection_request );
			if ( ! self::anonymous_principal() || ! self::valid_rest_response( $collection_response ) ) {
				return null;
			}
			$collection = $collection_response->get_data();
			if ( ! self::valid_collection( $collection, $collection_id ) ) {
				return null;
			}

			$membership = self::collection_membership( $collection['items'] );
			if ( null === $membership ) {
				return null;
			}
			$selected_ids = Free_Library_Collection_Preview::select( $membership, $selection );
			if ( count( $selected_ids ) > 100 ) {
				return null;
			}

			$projection = array(
				'title'       => $collection['title'],
				'description' => $collection['description'],
				'permalink'   => $collection['permalink'],
				'items'       => array(),
			);
			if ( empty( $selected_ids ) ) {
				return $projection;
			}

			$item_request = new WP_REST_Request( 'GET', '/free-library/v1/items' );
			$item_request->set_query_params(
				array(
					'include'       => implode( ',', $selected_ids ),
					'per_page'      => 100,
					'hierarchy'     => 'omit',
					'collection_id' => $collection_id,
				)
			);
			$item_response = rest_do_request( $item_request );
			if ( ! self::anonymous_principal() || ! self::valid_rest_response( $item_response ) ) {
				return null;
			}
			$item_rows = $item_response->get_data();
			if ( ! is_array( $item_rows ) ) {
				return null;
			}

			$items_by_id = array();
			foreach ( $item_rows as $item_row ) {
				if ( ! is_array( $item_row ) || ! array_key_exists( 'id', $item_row ) || ! is_string( $item_row['title'] ?? null ) || ! is_string( $item_row['permalink'] ?? null ) ) {
					return null;
				}
				$item_id = self::positive_id( $item_row['id'] );
				if ( null === $item_id ) {
					return null;
				}
				if ( ! isset( $items_by_id[ (string) $item_id ] ) ) {
					$items_by_id[ (string) $item_id ] = array(
						'id'        => $item_id,
						'title'     => $item_row['title'],
						'permalink' => $item_row['permalink'],
					);
				}
			}

			foreach ( $selected_ids as $selected_id ) {
				if ( isset( $items_by_id[ (string) $selected_id ] ) ) {
					$projection['items'][] = $items_by_id[ (string) $selected_id ];
				}
			}
			return $projection;
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Check the selection container before reading its required keys.
	 *
	 * @param array<string,mixed> $selection Caller-supplied selection.
	 */
	private static function valid_selection( array $selection ): bool {
		return array_key_exists( 'limit', $selection )
			&& array_key_exists( 'item_ids', $selection )
			&& ( null === $selection['limit'] || is_int( $selection['limit'] ) )
			&& ( null === $selection['item_ids'] || is_array( $selection['item_ids'] ) );
	}

	/**
	 * Recheck the current principal after callbacks may have changed it.
	 *
	 * @phpstan-impure
	 */
	private static function anonymous_principal(): bool {
		return 0 === (int) get_current_user_id();
	}

	/**
	 * Accept only successful canonical REST responses.
	 *
	 * @param mixed $response REST dispatch result.
	 */
	private static function valid_rest_response( $response ): bool {
		return ! is_wp_error( $response )
			&& is_a( $response, 'WP_REST_Response' )
			&& 200 === (int) $response->get_status();
	}

	/**
	 * Check the public collection fields needed by the minimal projection.
	 *
	 * @param mixed $collection    Collection response data.
	 * @param int   $collection_id Expected collection identity.
	 */
	private static function valid_collection( $collection, int $collection_id ): bool {
		return is_array( $collection )
			&& self::matching_id( $collection['id'] ?? null, $collection_id )
			&& 'public' === ( $collection['visibility'] ?? null )
			&& is_string( $collection['display_mode'] ?? null )
			&& 'subcollections' !== $collection['display_mode']
			&& is_array( $collection['items'] ?? null )
			&& is_string( $collection['title'] ?? null )
			&& is_string( $collection['description'] ?? null )
			&& is_string( $collection['permalink'] ?? null );
	}

	/**
	 * Extract canonical item identities without inferring missing membership.
	 *
	 * @param array<int,mixed> $items Collection membership records.
	 * @return array<int,int>|null
	 */
	private static function collection_membership( array $items ): ?array {
		$membership = array();
		foreach ( $items as $item ) {
			$id     = is_array( $item ) ? ( $item['id'] ?? null ) : $item;
			$parsed = Free_Library_Collection_Preview::parse( null, $id );
			if ( null === $parsed || ! is_array( $parsed['item_ids'] ) || 1 !== count( $parsed['item_ids'] ) ) {
				return null;
			}
			$membership[] = $parsed['item_ids'][0];
		}
		return $membership;
	}

	/**
	 * Parse one positive canonical item identity.
	 *
	 * @param mixed $value Candidate identity.
	 */
	private static function positive_id( $value ): ?int {
		$parsed = Free_Library_Collection_Preview::parse( null, $value );
		return null !== $parsed && is_array( $parsed['item_ids'] ) && 1 === count( $parsed['item_ids'] )
			? $parsed['item_ids'][0]
			: null;
	}

	/**
	 * REST IDs are emitted as canonical integers or canonical decimal strings.
	 *
	 * @param mixed $value    Candidate identity.
	 * @param int   $expected Expected identity.
	 */
	private static function matching_id( $value, int $expected ): bool {
		return ( is_int( $value ) && $value === $expected )
			|| ( is_string( $value ) && (string) $expected === $value );
	}
}

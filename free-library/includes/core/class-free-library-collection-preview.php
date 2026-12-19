<?php
/**
 * Parse bounded collection selection without reading or granting membership.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses preview inputs and selects already authorized membership in its order.
 */
final class Free_Library_Collection_Preview {
	private const MAX_ITEM_ID      = 9007199254740991;
	private const MAX_ITEM_IDS     = 100;
	private const MAX_INPUT_LENGTH = 2000;

	/**
	 * Parse optional preview attributes without broadening invalid input.
	 *
	 * @param mixed $limit Optional raw result limit.
	 * @param mixed $item_ids Optional raw comma-separated or single item ID.
	 * @return array{limit:int|null,item_ids:array<int,int>|null}|null Canonical selection or invalid input.
	 */
	public static function parse( $limit = null, $item_ids = null ): ?array {
		$parsed_limit = self::parse_limit( $limit );
		if ( false === $parsed_limit ) {
			return null;
		}
		$parsed_item_ids = self::parse_item_ids( $item_ids );
		if ( false === $parsed_item_ids ) {
			return null;
		}
		return array(
			'limit'    => $parsed_limit,
			'item_ids' => $parsed_item_ids,
		);
	}

	/**
	 * Filter authorized membership in its existing order, then apply the limit.
	 *
	 * @param array<int,int>                                       $ids Already authorized membership in its existing order.
	 * @param array{limit?:int|null,item_ids?:array<int,int>|null} $selection Optional selection constraints.
	 * @return array<int,int> Unique selected membership in its original order.
	 */
	public static function select( array $ids, array $selection ): array {
		$allowed = null;
		if ( array_key_exists( 'item_ids', $selection ) && null !== $selection['item_ids'] ) {
			$allowed = array();
			foreach ( $selection['item_ids'] as $item_id ) {
				$allowed[ (string) $item_id ] = true;
			}
		}

		$seen     = array();
		$selected = array();
		foreach ( $ids as $item_id ) {
			$key = (string) $item_id;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( null !== $allowed && ! isset( $allowed[ $key ] ) ) {
				continue;
			}
			$selected[] = $item_id;
		}

		$limit = $selection['limit'] ?? null;
		return null === $limit ? $selected : array_slice( $selected, 0, $limit );
	}

	/**
	 * Parse a canonical limit while distinguishing omission from invalid input.
	 *
	 * @param mixed $value Raw optional limit.
	 * @return int|null|false Canonical limit, omission or invalid input.
	 */
	private static function parse_limit( $value ) {
		if ( null === $value ) {
			return null;
		}
		if ( is_int( $value ) ) {
			return $value >= 1 && $value <= 100 ? $value : false;
		}
		if ( ! is_string( $value ) ) {
			return false;
		}

		$value = self::trim_ascii( $value );
		if ( '' === $value ) {
			return null;
		}
		if ( 1 !== preg_match( '/\A[1-9][0-9]*\z/D', $value ) ) {
			return false;
		}
		$parsed = (int) $value;
		return $parsed >= 1 && $parsed <= 100 && (string) $parsed === $value ? $parsed : false;
	}

	/**
	 * Parse bounded canonical item IDs without changing their first-seen order.
	 *
	 * @param mixed $value Raw optional item IDs.
	 * @return array<int,int>|null|false Unique IDs, omission or invalid input.
	 */
	private static function parse_item_ids( $value ) {
		if ( null === $value ) {
			return null;
		}
		if ( is_int( $value ) ) {
			return $value >= 1 && $value <= self::MAX_ITEM_ID ? array( $value ) : false;
		}
		if ( ! is_string( $value ) ) {
			return false;
		}
		if ( strlen( $value ) > self::MAX_INPUT_LENGTH ) {
			return false;
		}

		$value = self::trim_ascii( $value );
		if ( '' === $value ) {
			return null;
		}

		$ids  = array();
		$seen = array();
		foreach ( explode( ',', $value ) as $raw_token ) {
			$token = self::trim_ascii( $raw_token );
			if ( 1 !== preg_match( '/\A[1-9][0-9]*\z/D', $token ) || ! self::within_item_id_limit( $token ) ) {
				return false;
			}
			$item_id = (int) $token;
			if ( ! isset( $seen[ (string) $item_id ] ) ) {
				$seen[ (string) $item_id ] = true;
				$ids[]                     = $item_id;
				if ( count( $ids ) > self::MAX_ITEM_IDS ) {
					return false;
				}
			}
		}
		return $ids;
	}

	/**
	 * Compare canonical decimal digits with the supported item-ID maximum.
	 *
	 * @param string $value Canonical positive decimal digits.
	 * @return bool Whether the value fits the supported maximum.
	 */
	private static function within_item_id_limit( string $value ): bool {
		$maximum = (string) self::MAX_ITEM_ID;
		return strlen( $value ) < strlen( $maximum )
			|| ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) <= 0 );
	}

	/**
	 * Remove only the supported surrounding ASCII whitespace.
	 *
	 * @param string $value Raw input token.
	 * @return string Input without surrounding ASCII whitespace.
	 */
	private static function trim_ascii( string $value ): string {
		return (string) preg_replace( '/\A[\x09-\x0D ]+|[\x09-\x0D ]+\z/', '', $value );
	}
}

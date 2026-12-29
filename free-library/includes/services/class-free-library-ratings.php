<?php
/**
 * What a person thinks of a work, for that person alone.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Installation_Context', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-installation-context.php';
}

/**
 * One to five stars per person and work.
 *
 * They are apart from the public reviews: nobody else sees them, and no text is asked for. Each is a record of its own
 * among the person's WordPress data, so that two at once never overwrite one another.
 */
final class Free_Library_Ratings {
	/** The number of the work follows. */
	const META_PREFIX = '_free_library_rating_';

	const MOST = 5;

	/** Whether people can rate works for themselves here: `on` or `off`, and until somebody chooses, the kind of library decides. */
	public static function are_used(): bool {
		$chosen = get_option( 'free_library_personal_ratings', '' );
		return in_array( $chosen, array( 'on', 'off' ), true ) ? 'on' === $chosen : Free_Library_Installation_Context::is_for_own_use();
	}

	/** What stands before the number of a work. Sites of one network share their people, but not their works. */
	private static function prefix(): string {
		return self::META_PREFIX . ( is_multisite() && ! is_main_site() ? get_current_blog_id() . '_' : '' );
	}

	/**
	 * Where the stars of everybody for one work are kept.
	 *
	 * @param int $item_id Work.
	 */
	public static function key( int $item_id ): string {
		return self::prefix() . $item_id;
	}

	/**
	 * Everything a person has rated.
	 *
	 * @param int $user_id Person.
	 * @return array<int,int> Stars by work.
	 */
	public static function of( int $user_id ): array {
		$ratings = array();
		$prefix  = self::prefix();
		$all     = $user_id > 0 ? get_user_meta( $user_id ) : array();
		foreach ( is_array( $all ) ? $all : array() as $key => $values ) {
			$number  = str_starts_with( (string) $key, $prefix ) ? substr( (string) $key, strlen( $prefix ) ) : '';
			$item_id = ctype_digit( $number ) ? (int) $number : 0;
			$stars   = is_array( $values ) ? (int) ( $values[0] ?? 0 ) : 0;
			if ( $item_id > 0 && $stars >= 1 && $stars <= self::MOST ) {
				$ratings[ $item_id ] = $stars;
			}
		}
		ksort( $ratings );
		return $ratings;
	}

	/**
	 * Keep a person's stars for a work, or with 0 take them away.
	 *
	 * @param int $user_id Person.
	 * @param int $item_id Work.
	 * @param int $stars   0 to 5.
	 * @return bool Whether it now stands as asked.
	 */
	public static function set( int $user_id, int $item_id, int $stars ): bool {
		if ( $user_id <= 0 || $item_id <= 0 || $stars < 0 || $stars > self::MOST ) {
			return false;
		}
		if ( 0 === $stars ) {
			delete_user_meta( $user_id, self::key( $item_id ) );
		} else {
			update_user_meta( $user_id, self::key( $item_id ), (string) $stars );
		}
		return (int) get_user_meta( $user_id, self::key( $item_id ), true ) === $stars;
	}

	/**
	 * Take away everything a person has rated.
	 *
	 * @param int $user_id Person.
	 * @return int|null How many there were, or null when some are still there.
	 */
	public static function erase( int $user_id ): ?int {
		$ratings = self::of( $user_id );
		foreach ( array_keys( $ratings ) as $item_id ) {
			delete_user_meta( $user_id, self::key( $item_id ) );
		}
		return array() === self::of( $user_id ) ? count( $ratings ) : null;
	}

	/**
	 * The column `my_rating` for a list of works `i`: 0 for what the person has not rated.
	 *
	 * @param int $user_id Person.
	 */
	public static function select_sql( int $user_id ): string {
		global $wpdb;
		return ", COALESCE((SELECT MAX(CAST(um_rating.meta_value AS UNSIGNED)) FROM {$wpdb->usermeta} um_rating WHERE um_rating.user_id = " . $user_id
			. " AND um_rating.meta_key = CONCAT('" . self::prefix() . "', i.id)), 0) AS my_rating";
	}
}

<?php
/**
 * Which account a source belongs to (ADR-0227).
 *
 * One option, kept off the autoload cache, because a further step in the source
 * tables would stop every source until somebody has run it, and there are a
 * handful of sources.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Own_Works', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
}

/**
 * The owner of each source: an account that keeps its works, or nobody.
 */
final class Free_Library_Source_Owners {
	/**
	 * The owner of a source, or 0 when it is everybody's or the entry is damaged.
	 *
	 * @param string $source_uuid Source UUID.
	 */
	public static function of( string $source_uuid ): int {
		$owners = get_option( 'free_library_source_owners', array() );
		if ( ! is_array( $owners ) || ! array_key_exists( $source_uuid, $owners ) ) {
			return 0;
		}
		$owner = $owners[ $source_uuid ];
		return is_int( $owner ) && $owner > 0 ? $owner : 0;
	}

	/** Whether any source has an owner. */
	public static function are_any(): bool {
		return array() !== self::valid();
	}

	/**
	 * Give a source an owner, or take its owner away with 0.
	 *
	 * @param string $source_uuid Source UUID.
	 * @param int    $owner       Account, or 0 for everybody's.
	 */
	public static function set( string $source_uuid, int $owner ): bool {
		if ( $owner < 0 ) {
			return false;
		}
		$stored = get_option( 'free_library_source_owners', array() );
		$owners = is_array( $stored ) ? $stored : array();
		if ( $owner > 0 ) {
			$owners[ $source_uuid ] = $owner;
			update_option( 'free_library_source_owners', $owners, false );
			$read = get_option( 'free_library_source_owners', array() );
			return is_array( $read ) && ( $read[ $source_uuid ] ?? null ) === $owner;
		}
		if ( ! array_key_exists( $source_uuid, $owners ) ) {
			return true;
		}
		unset( $owners[ $source_uuid ] );
		$owners = array_filter(
			$owners,
			static fn( $value ): bool => is_int( $value ) && $value > 0
		);
		if ( array() === $owners ) {
			delete_option( 'free_library_source_owners' );
		} else {
			update_option( 'free_library_source_owners', $owners, false );
		}
		$read = get_option( 'free_library_source_owners', array() );
		return ! is_array( $read ) || ! array_key_exists( $source_uuid, $read );
	}

	/**
	 * Give every source of one account to another.
	 *
	 * @param int $from Account that closes.
	 * @param int $to   Its heir.
	 */
	public static function hand_over( int $from, int $to ): bool {
		if ( $from < 1 || $to < 1 || $from === $to ) {
			return $from >= 1 && $to >= 1;
		}
		$stored  = get_option( 'free_library_source_owners', array() );
		$owners  = is_array( $stored ) ? $stored : array();
		$changed = false;
		foreach ( $owners as $source_uuid => $owner ) {
			if ( $owner === $from ) {
				$owners[ $source_uuid ] = $to;
				$changed                = true;
			}
		}
		if ( ! $changed ) {
			return true;
		}
		update_option( 'free_library_source_owners', $owners, false );
		$read = get_option( 'free_library_source_owners', array() );
		if ( ! is_array( $read ) ) {
			return false;
		}
		foreach ( $owners as $source_uuid => $owner ) {
			if ( $owner === $to && ( $read[ $source_uuid ] ?? null ) !== $to ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether an account may own a source: it may add books of its own.
	 *
	 * @param int $user Account.
	 */
	public static function may_own( int $user ): bool {
		return Free_Library_Own_Works::may_add( $user );
	}

	/**
	 * Whether an account may look after everybody's sources by capability, whatever the switch of sources with an owner says.
	 *
	 * @param int $user Account.
	 */
	public static function may_look_after( int $user ): bool {
		if ( $user < 1 ) {
			return false;
		}
		if ( class_exists( 'Free_Library_Membership_Adapter', false ) && ! Free_Library_Membership_Adapter::is_approved_principal( $user ) ) {
			return false;
		}
		return user_can( $user, 'manage_options' ) || user_can( $user, 'free_library_manage_sources' );
	}

	/**
	 * Whether an account owns any source.
	 *
	 * @param int $user Account.
	 */
	public static function owns_any( int $user ): bool {
		if ( $user < 1 ) {
			return false;
		}
		return in_array( $user, array_values( self::valid() ), true );
	}

	/**
	 * Whether the folders of a source are shown to an account: everybody's to
	 * whoever may look after sources, a source with an owner to that owner only.
	 *
	 * @param string $source_uuid Source UUID.
	 * @param int    $user        Account.
	 */
	public static function is_open_to( string $source_uuid, int $user ): bool {
		if ( $user < 1 ) {
			return false;
		}
		$owner = self::of( $source_uuid );
		if ( $owner > 0 ) {
			return $owner === $user;
		}
		return self::may_look_after( $user );
	}

	/**
	 * Read the option as a map of valid entries.
	 *
	 * @return array<string,int>
	 */
	private static function valid(): array {
		$stored = get_option( 'free_library_source_owners', array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}
		$valid = array();
		foreach ( $stored as $source_uuid => $owner ) {
			if ( is_string( $source_uuid ) && is_int( $owner ) && $owner > 0 ) {
				$valid[ $source_uuid ] = $owner;
			}
		}
		return $valid;
	}
}

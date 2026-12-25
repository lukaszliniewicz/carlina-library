<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Two small stand-ins.
/**
 * Stand for the rules of issue numbers and of names that may be one person,
 * which have tests of their own. Only what the Doctor test needs.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

final class Free_Library_Issue_Number {
	public static function key( string $volume, string $number, string $date ): string {
		$digits = preg_replace( '/[^0-9]/', '', $volume ) . '/' . preg_replace( '/[^0-9]/', '', $number );
		return '/' === $digits ? '' : $digits . '/' . ( preg_match( '/[0-9]{4}/', $date, $year ) ? $year[0] : '' );
	}
}

final class Free_Library_Same_Person {
	/** What the last call was given. */
	public static array $given = array();

	public static function groups( array $people ): array {
		self::$given = $people;
		$named       = array();
		foreach ( $people as $person ) {
			$named[ strtolower( str_replace( '.', '', $person['name'] ) ) ][] = $person['id'];
		}
		$groups = array();
		foreach ( $named as $ids ) {
			if ( count( $ids ) > 1 ) {
				$groups[] = array( 'ids' => $ids, 'reason' => 'same_name' );
			}
		}
		return $groups;
	}
}

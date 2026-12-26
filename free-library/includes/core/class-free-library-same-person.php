<?php
/**
 * People who may be recorded twice.
 *
 * Names are all that is compared, so a group is a question for a person to
 * answer. Nothing here reads or writes anything.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Group the records whose names may be those of one person. */
final class Free_Library_Same_Person {
	/** Reasons, the strongest last. */
	const REASONS = array(
		1 => 'initials',
		2 => 'other_name',
		3 => 'same_name',
	);

	/**
	 * Propose the groups.
	 *
	 * @param list<array{id:int,name:string,others:list<string>,network:bool,organisation:bool}> $people Everybody.
	 * @return list<array{ids:list<int>,reason:'same_name'|'other_name'|'initials'}> Groups of two or more, ids in the order given; nobody is in two.
	 */
	public static function groups( array $people ): array {
		$names    = array();
		$others   = array();
		$families = array();
		foreach ( $people as $at => $person ) {
			$written = $person['organisation'] ? $person['name'] : Free_Library_Person_Name::natural( $person['name'] );
			$name    = self::fold( $written );
			if ( '' !== $name ) {
				$names[ $name ][] = $at;
			}
			foreach ( $person['others'] as $other ) {
				$other = self::fold( $person['organisation'] ? $other : Free_Library_Person_Name::natural( $other ) );
				if ( '' !== $other && $other !== $name ) {
					$others[ $other ][ $at ] = $at;
				}
			}
			$parts = $person['organisation'] ? null : self::parts( $written );
			if ( null !== $parts ) {
				// Given names can only fit when they open with the same letter.
				$families[ $parts['family'] . "\n" . mb_substr( $parts['given'][0], 0, 1, 'UTF-8' ) ][ $at ] = $parts;
			}
		}

		$parent = array();
		$rank   = array();
		foreach ( $names as $key => $same ) {
			foreach ( $same as $at ) {
				self::join( $parent, $rank, $same[0], $at, 3 );
			}
			foreach ( $others[ $key ] ?? array() as $at ) {
				self::join( $parent, $rank, $same[0], $at, 2 );
			}
		}
		foreach ( $others as $known_as ) {
			$first = (int) reset( $known_as );
			foreach ( $known_as as $at ) {
				self::join( $parent, $rank, $first, $at, 2 );
			}
		}

		foreach ( $families as $family ) {
			foreach ( $family as $at => $parts ) {
				// Only a pair with an initial can fit, so only those with one look around.
				if ( ! $parts['initials'] ) {
					continue;
				}
				foreach ( $family as $with => $theirs ) {
					if ( $with === $at
						|| ( $people[ $at ]['network'] && $people[ $with ]['network'] )
						|| ! self::fit( $parts, $theirs ) ) {
						continue;
					}
					self::join( $parent, $rank, $at, $with, 1 );
				}
			}
		}

		$members = array();
		foreach ( $people as $at => $person ) {
			$members[ self::root( $parent, $at ) ][] = $person['id'];
		}
		$groups = array();
		foreach ( $members as $root => $ids ) {
			if ( count( $ids ) > 1 ) {
				$groups[] = array(
					'ids'    => $ids,
					'reason' => self::REASONS[ $rank[ $root ] ],
				);
			}
		}
		return $groups;
	}

	/**
	 * A name without case, accents, dots, hyphens and double spaces.
	 *
	 * Marks are only taken off Latin and Greek letters: elsewhere they tell
	 * one name from another.
	 *
	 * @param string $name Name in natural order.
	 * @return string
	 */
	private static function fold( string $name ): string {
		if ( class_exists( 'Normalizer' ) ) {
			$name = (string) Normalizer::normalize( $name, Normalizer::FORM_KD );
			$name = (string) preg_replace( '/([\p{Latin}\p{Greek}])\p{Mn}+/u', '$1', $name );
			$name = (string) Normalizer::normalize( $name, Normalizer::FORM_C );
		}
		$name = strtr(
			mb_strtolower( $name, 'UTF-8' ),
			array(
				'ß' => 'ss',
				'æ' => 'ae',
				'œ' => 'oe',
				'ø' => 'o',
				'ł' => 'l',
				'đ' => 'd',
				'ё' => 'е',
			)
		);
		$name = (string) preg_replace( '/[\x27\x{2019}\x{02B9}-\x{02BF}]+/u', '', $name );
		return trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', $name ) );
	}

	/**
	 * Part a name into the family name and the given names.
	 *
	 * @param string $name Name in natural order.
	 * @return array{family:string,given:non-empty-list<string>,initials:bool,suffix:string}|null Null when it can only be compared as a whole.
	 */
	private static function parts( string $name ): ?array {
		// In these scripts one sign can be a whole given name, not an initial.
		if ( 1 === preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $name ) ) {
			return null;
		}
		$words = preg_split( '/[\s.,]+/u', $name, -1, PREG_SPLIT_NO_EMPTY );
		$words = false === $words ? array() : $words;

		$suffix = '';
		if ( count( $words ) > 2 && 1 === preg_match( '/^(?:jr|sr|ii|iii|iv)$/i', end( $words ) ) ) {
			$suffix = self::fold( (string) array_pop( $words ) );
		}

		// A hyphenated family name stays one; its particles belong to it.
		$family = self::fold( (string) array_pop( $words ) );
		while ( count( $words ) > 1 ) {
			$particle = mb_strtolower( (string) end( $words ), 'UTF-8' );
			if ( false === strpos( Free_Library_Person_Name::PARTICLES, " {$particle} " ) && false === strpos( Free_Library_Person_Name::PARTICLES, " {$particle}. " ) ) {
				break;
			}
			$family = self::fold( (string) array_pop( $words ) ) . ' ' . $family;
		}

		$given = array();
		foreach ( $words as $word ) {
			foreach ( explode( ' ', self::fold( $word ) ) as $part ) {
				if ( '' !== $part ) {
					$given[] = $part;
				}
			}
		}
		if ( '' === $family || ! $given ) {
			return null;
		}

		$initials = false;
		foreach ( $given as $part ) {
			$initials = $initials || 1 === mb_strlen( $part, 'UTF-8' );
		}
		return array(
			'family'   => $family,
			'given'    => $given,
			'initials' => $initials,
			'suffix'   => $suffix,
		);
	}

	/**
	 * Whether two sets of given names fit one after the other.
	 *
	 * @param array{given:non-empty-list<string>,suffix:string} $one One name.
	 * @param array{given:non-empty-list<string>,suffix:string} $two Another of the same family name.
	 * @return bool
	 */
	private static function fit( array $one, array $two ): bool {
		// "Jr." and "Sr." are two people.
		if ( '' !== $one['suffix'] && '' !== $two['suffix'] && $one['suffix'] !== $two['suffix'] ) {
			return false;
		}
		foreach ( $one['given'] as $at => $first ) {
			$second = $two['given'][ $at ] ?? null;
			if ( null === $second ) {
				break;
			}
			if ( $first !== $second
				&& ! ( 1 === mb_strlen( $first, 'UTF-8' ) && 0 === strpos( $second, $first ) )
				&& ! ( 1 === mb_strlen( $second, 'UTF-8' ) && 0 === strpos( $first, $second ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The record that stands for a group.
	 *
	 * @param array<int,int> $parent Links towards each group's record.
	 * @param int            $at     Position of one record.
	 * @return int
	 */
	private static function root( array &$parent, int $at ): int {
		while ( isset( $parent[ $at ] ) ) {
			if ( isset( $parent[ $parent[ $at ] ] ) ) {
				$parent[ $at ] = $parent[ $parent[ $at ] ];
			}
			$at = $parent[ $at ];
		}
		return $at;
	}

	/**
	 * Put two records in one group, which keeps its strongest reason.
	 *
	 * @param array<int,int> $parent Links towards each group's record.
	 * @param array<int,int> $rank   Reason of each group, by its record.
	 * @param int            $one    Position of one record.
	 * @param int            $two    Position of another.
	 * @param int            $reason Key of REASONS.
	 * @return void
	 */
	private static function join( array &$parent, array &$rank, int $one, int $two, int $reason ): void {
		// A record joined with itself says nothing.
		if ( $one === $two ) {
			return;
		}
		$one = self::root( $parent, $one );
		$two = self::root( $parent, $two );
		if ( $one === $two ) {
			$rank[ $one ] = max( $rank[ $one ], $reason );
			return;
		}
		$rank[ $one ]   = max( $reason, $rank[ $one ] ?? 0, $rank[ $two ] ?? 0 );
		$parent[ $two ] = $one;
	}
}

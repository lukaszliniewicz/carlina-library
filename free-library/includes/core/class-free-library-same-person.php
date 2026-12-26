<?php
/**
 * People who may be recorded twice.
 *
 * Names and identifiers are compared, so a group is a question for a person to
 * answer. Nothing here reads or writes anything.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Group the records which may be of one person. */
final class Free_Library_Same_Person {
	/** Reasons, the strongest last. */
	const REASONS = array(
		1 => 'initials',
		2 => 'other_name',
		3 => 'same_name',
		4 => 'same_identifier',
	);

	/** Identifiers of which one person has only one: two values are two people. */
	const DISTINCT = array( 'wikidata', 'isni', 'orcid' );

	/**
	 * Propose the groups.
	 *
	 * @param list<array{id:int,name:string,others:list<string>,network:bool,organisation:bool,confirmed?:bool,identifiers?:array<string,string>}> $people Everybody.
	 * @return list<array{ids:list<int>,reason:'same_identifier'|'same_name'|'other_name'|'initials'}> Groups of two or more, ids in the order given; nobody is in two.
	 *                                                                                          Two confirmed people are never in one.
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
		// What each group already knows of its person, by its record.
		$known  = array();
		$shared = array();
		foreach ( $people as $at => $person ) {
			if ( ! empty( $person['confirmed'] ) ) {
				$known[ $at ]['confirmed'] = 'yes';
			}
			foreach ( $person['identifiers'] ?? array() as $scheme => $value ) {
				$shared[ $scheme . "\n" . $value ][] = $at;
				if ( in_array( $scheme, self::DISTINCT, true ) ) {
					$known[ $at ][ $scheme ] = $value;
				}
			}
		}

		// The strongest reasons first, so that a weaker one cannot take a record
		// into a group which keeps it from the person it belongs to.
		foreach ( $shared as $same ) {
			self::gather( $parent, $rank, $known, $same, 4 );
		}
		foreach ( $names as $same ) {
			self::gather( $parent, $rank, $known, $same, 3 );
		}
		foreach ( $names as $key => $same ) {
			if ( isset( $others[ $key ] ) ) {
				self::gather( $parent, $rank, $known, array_merge( $same, array_values( $others[ $key ] ) ), 2 );
			}
		}
		foreach ( $others as $known_as ) {
			self::gather( $parent, $rank, $known, array_values( $known_as ), 2 );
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
					self::join( $parent, $rank, $known, $at, $with, 1 );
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
	 * Group records that share something. What is known can keep two of them
	 * apart, so each is held against one record of every group so far.
	 *
	 * @param array<int,int> $parent Links towards each group's record.
	 * @param array<int,int> $rank   Reason of each group, by its record.
	 * @param array<int,array<string,string>> $known What each group knows of its person, by its record.
	 * @param list<int>      $same   Positions of the records.
	 * @param int            $reason Key of REASONS.
	 * @return void
	 */
	private static function gather( array &$parent, array &$rank, array &$known, array $same, int $reason ): void {
		$apart = array();
		foreach ( $same as $at ) {
			foreach ( $apart as $one ) {
				if ( self::join( $parent, $rank, $known, $one, $at, $reason ) ) {
					continue 2;
				}
			}
			$apart[] = $at;
		}
	}

	/**
	 * Put two records in one group, which keeps its strongest reason, unless
	 * what is known of them says they are two people.
	 *
	 * @param array<int,int> $parent Links towards each group's record.
	 * @param array<int,int> $rank   Reason of each group, by its record.
	 * @param array<int,array<string,string>> $known What each group knows of its person, by its record.
	 * @param int            $one    Position of one record.
	 * @param int            $two    Position of another.
	 * @param int            $reason Key of REASONS.
	 * @return bool Whether they are in one group now.
	 */
	private static function join( array &$parent, array &$rank, array &$known, int $one, int $two, int $reason ): bool {
		// A record joined with itself says nothing.
		if ( $one === $two ) {
			return true;
		}
		$one = self::root( $parent, $one );
		$two = self::root( $parent, $two );
		if ( $one === $two ) {
			$rank[ $one ] = max( $rank[ $one ], $reason );
			return true;
		}
		$ours   = $known[ $one ] ?? array();
		$theirs = $known[ $two ] ?? array();
		foreach ( array_intersect_key( $ours, $theirs ) as $fact => $value ) {
			if ( 'confirmed' === $fact || $value !== $theirs[ $fact ] ) {
				return false;
			}
		}
		$known[ $one ]  = $ours + $theirs;
		$rank[ $one ]   = max( $reason, $rank[ $one ] ?? 0, $rank[ $two ] ?? 0 );
		$parent[ $two ] = $one;
		return true;
	}
}

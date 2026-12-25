<?php
/**
 * The order of the issues of a periodical.
 *
 * The same order as sortChildItems( items, 'chronology', 'asc' ) in
 * src/utils/sorting.ts. Both are tested against tests/fixtures/issue-order.json.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Put issues by year, volume, number, month and day, then title. */
final class Free_Library_Issue_Order {
	/** The type that makes a child an issue. */
	const ISSUE_TYPE = 'periodical-issue';

	/**
	 * The rows in the order of issues, ascending.
	 *
	 * @template T of array<array-key,mixed>|object
	 * @param array<array-key,T> $rows Rows with `id`, `title`, `part_detail_1`, `part_detail_2` and `date_display`.
	 * @return list<T>
	 */
	public static function sort( array $rows ): array {
		$keyed = array();
		foreach ( $rows as $row ) {
			$keyed[] = array( self::position( (array) $row ), $row );
		}
		usort(
			$keyed,
			static function ( array $left, array $right ): int {
				return self::compare( $left[0], $right[0] );
			}
		);
		return array_column( $keyed, 1 );
	}

	/**
	 * Order the children of a periodical where nobody has set an order by hand.
	 *
	 * Anything else, such as the parts of a book or a course, is a reading
	 * sequence and stays as it is.
	 *
	 * @template T of array<array-key,mixed>|object
	 * @param array<array-key,T> $rows Rows that also have `type_slug`, `parent_id` and `menu_order`.
	 * @return array<array-key,T>
	 */
	public static function arrange( array $rows ): array {
		$first = null;
		foreach ( $rows as $row ) {
			$fields = (array) $row;
			if ( self::ISSUE_TYPE !== ( $fields['type_slug'] ?? '' ) ) {
				return $rows;
			}
			$place   = array( (int) ( $fields['parent_id'] ?? 0 ), (int) ( $fields['menu_order'] ?? 0 ) );
			$first ??= $place;
			if ( $place !== $first ) {
				return $rows;
			}
		}
		return self::sort( $rows );
	}

	/**
	 * Read once what one row is ordered by.
	 *
	 * @param array<array-key,mixed> $row One row.
	 * @return array{year:int|null,volume:array{year:int|null,sequence:string|null,label:string},number:array{year:int|null,sequence:string|null,label:string},calendar:int,title:string,id:int}
	 */
	private static function position( array $row ): array {
		$text   = static fn( string $key ): string => isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? stripslashes( (string) $row[ $key ] ) : '';
		$date   = $text( 'date_display' );
		$label  = Free_Library_Issue_Number::normalise( $date );
		$number = Free_Library_Issue_Number::designation( $text( 'part_detail_2' ) );

		// A year that is there but not clear is not missing, so the number does not stand in for it.
		$year = '' === $label ? $number['year'] : Free_Library_Issue_Number::year( $date );
		if ( null !== $year && null !== $number['year'] && $year !== $number['year'] ) {
			$year = null;
		}

		return array(
			'year'     => $year,
			'volume'   => Free_Library_Issue_Number::designation( $text( 'part_detail_1' ) ),
			'number'   => $number,
			'calendar' => self::calendar( $label, $year ),
			'title'    => Free_Library_Issue_Number::normalise( $text( 'title' ) ),
			'id'       => (int) ( $row['id'] ?? 0 ),
		);
	}

	/**
	 * Compare two positions.
	 *
	 * @param array{year:int|null,volume:array{year:int|null,sequence:string|null,label:string},number:array{year:int|null,sequence:string|null,label:string},calendar:int,title:string,id:int} $left  One.
	 * @param array{year:int|null,volume:array{year:int|null,sequence:string|null,label:string},number:array{year:int|null,sequence:string|null,label:string},calendar:int,title:string,id:int} $right Other.
	 * @return int
	 */
	private static function compare( array $left, array $right ): int {
		$order = ( null === $left['year'] ) <=> ( null === $right['year'] );
		$order = 0 !== $order ? $order : $left['year'] <=> $right['year'];
		$order = 0 !== $order ? $order : self::compare_designations( $left['volume'], $right['volume'] );
		$order = 0 !== $order ? $order : self::compare_designations( $left['number'], $right['number'] );
		$order = 0 !== $order ? $order : $left['calendar'] <=> $right['calendar'];
		$order = 0 !== $order ? $order : self::compare_natural( $left['title'], $right['title'] );
		return 0 !== $order ? $order : $left['id'] <=> $right['id'];
	}

	/**
	 * Numbers first, then other labels, then what is missing.
	 *
	 * @param array{year:int|null,sequence:string|null,label:string} $left  One volume or number.
	 * @param array{year:int|null,sequence:string|null,label:string} $right Other.
	 * @return int
	 */
	private static function compare_designations( array $left, array $right ): int {
		$rank  = static fn( array $value ): int => null !== $value['sequence'] ? 0 : ( '' !== $value['label'] ? 1 : 2 );
		$order = $rank( $left ) <=> $rank( $right );
		return 0 !== $order ? $order : self::compare_natural( $left['sequence'] ?? $left['label'], $right['sequence'] ?? $right['label'] );
	}

	/**
	 * Compare normalised texts with runs of digits read as numbers, as compareNaturalText does.
	 *
	 * @param string $left  One text.
	 * @param string $right Other.
	 * @return int
	 */
	private static function compare_natural( string $left, string $right ): int {
		preg_match_all( '/[0-9]+|[^0-9]+/', $left, $one );
		preg_match_all( '/[0-9]+|[^0-9]+/', $right, $two );
		foreach ( $one[0] as $index => $token ) {
			if ( ! isset( $two[0][ $index ] ) ) {
				return 1;
			}
			$other = $two[0][ $index ];
			$digit = ctype_digit( $token );
			if ( ctype_digit( $other ) !== $digit ) {
				return $digit ? -1 : 1;
			}
			if ( $digit ) {
				$token = ltrim( $token, '0' );
				$other = ltrim( $other, '0' );
				$order = strlen( $token ) <=> strlen( $other );
				if ( 0 !== $order ) {
					return $order;
				}
			}
			// Byte order of UTF-8 is code point order.
			$order = strcmp( $token, $other ) <=> 0;
			if ( 0 !== $order ) {
				return $order;
			}
		}
		return count( $one[0] ) <=> count( $two[0] );
	}

	/**
	 * Month and day where the date states them, else 0.
	 *
	 * @param string   $date Normalised date.
	 * @param int|null $year Its year.
	 * @return int
	 */
	private static function calendar( string $date, ?int $year ): int {
		if ( null === $year ) {
			return 0;
		}
		if ( 1 === preg_match( '#^[0-9]{4}[-/.]([0-9]{1,2})(?:[-/.]([0-9]{1,2}))?$#D', $date, $iso ) && $iso[1] >= 1 && $iso[1] <= 12 ) {
			return (int) $iso[1] * 32 + (int) ( $iso[2] ?? 0 );
		}
		if ( 1 === preg_match( '#^([0-9]{1,2})[-/.]([0-9]{1,2})[-/.][0-9]{4}$#D', $date, $numeric ) ) {
			$first  = (int) $numeric[1];
			$second = (int) $numeric[2];
			// Where day first and month first both read, neither is chosen.
			if ( $first > 12 ) {
				return $second * 32 + $first;
			}
			return $second > 12 || $first === $second ? $first * 32 + $second : 0;
		}

		$months = array( 'jan(?:uary)?', 'feb(?:ruary)?', 'mar(?:ch)?', 'apr(?:il)?', 'may', 'jun(?:e)?', 'jul(?:y)?', 'aug(?:ust)?', 'sep(?:t(?:ember)?)?', 'oct(?:ober)?', 'nov(?:ember)?', 'dec(?:ember)?' );
		foreach ( $months as $index => $month ) {
			if ( 1 !== preg_match( "/^(?:([0-9]{1,2})\\s+)?{$month}\\.?\\s+(?:([0-9]{1,2}),?\\s+)?{$year}$/D", $date, $found ) ) {
				continue;
			}
			$day = (int) ( '' !== ( $found[1] ?? '' ) ? $found[1] : ( $found[2] ?? 0 ) );
			if ( 0 === $day || checkdate( $index + 1, $day, $year ) ) {
				return ( $index + 1 ) * 32 + $day;
			}
		}
		return 0;
	}
}

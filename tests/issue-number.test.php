<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the repository standalone *.test.php naming convention.
/**
 * Volume and issue numbers, on the examples the browser's parser also reads.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-issue-number.php';

$GLOBALS['issue_number_assertions'] = 0;

/**
 * Stop the fixture on an unmet invariant.
 *
 * @param bool   $condition Fixture condition.
 * @param string $message Fixture message.
 * @return void
 */
function issue_number_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Issue number test failed: {$message}\n" );
		exit( 1 );
	}
	++$GLOBALS['issue_number_assertions'];
}

/**
 * The key of one example.
 *
 * @param array{volume:string,number:string,date:string} $issue Example.
 * @return string
 */
function issue_number_key( array $issue ): string {
	return Free_Library_Issue_Number::key( $issue['volume'], $issue['number'], $issue['date'] );
}

$examples = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/issue-numbers.json' ), true );
issue_number_assert( is_array( $examples ) && ! in_array( array(), $examples, true ) && count( $examples ) > 0, 'the examples are there' );

foreach ( $examples['designations'] as $example ) {
	$read = Free_Library_Issue_Number::designation( $example['input'] );
	issue_number_assert( $example['sequence'] === $read['sequence'] && $example['year'] === $read['year'], 'designation of "' . $example['input'] . '"' );
}
foreach ( $examples['years'] as $example ) {
	issue_number_assert( Free_Library_Issue_Number::year( $example['input'] ) === $example['year'], 'year of "' . $example['input'] . '"' );
}
foreach ( $examples['same'] as $index => $group ) {
	$keys = array_unique( array_map( 'issue_number_key', $group ) );
	issue_number_assert( 1 === count( $keys ) && '' !== $keys[0], "one key for the same issue, group {$index}" );
}
foreach ( $examples['different'] as $index => $pair ) {
	issue_number_assert( issue_number_key( $pair[0] ) !== issue_number_key( $pair[1] ), "two keys for two issues, pair {$index}" );
}
foreach ( $examples['empty'] as $example ) {
	issue_number_assert( '' === issue_number_key( $example ), 'no key without a volume or a number' );
}

// The browser cannot sort by a year in dispute; a key must not take such issues for one.
issue_number_assert( Free_Library_Issue_Number::key( '', '3/2019', '2020' ) !== Free_Library_Issue_Number::key( '', '3/2018', '2020' ), 'a number and date that disagree stay apart' );
issue_number_assert( Free_Library_Issue_Number::key( '', '3/2019', '2020' ) !== Free_Library_Issue_Number::key( '', '3', '2020' ), 'a disputed year is not the date\'s year' );
issue_number_assert( '' === Free_Library_Issue_Number::key( '', str_repeat( '1', 4097 ), '' ), 'overlong input is not a number' );

echo 'Issue number tests passed (' . $GLOBALS['issue_number_assertions'] . " assertions).\n";

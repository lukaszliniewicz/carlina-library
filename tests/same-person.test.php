<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the repository standalone *.test.php naming convention.
/**
 * People who may be recorded twice. Every name here is invented.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-person-name.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-same-person.php';

$GLOBALS['same_person_assertions'] = 0;

/**
 * Stop the fixture on an unmet invariant.
 *
 * @param bool   $condition Fixture condition.
 * @param string $message Fixture message.
 * @return void
 */
function same_person_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Same person test failed: {$message}\n" );
		exit( 1 );
	}
	++$GLOBALS['same_person_assertions'];
}

/**
 * One record.
 *
 * @param int          $id Identifier.
 * @param string       $name Name.
 * @param list<string> $others Other names.
 * @param bool         $network Whether there is an account.
 * @param bool         $organisation Whether it is an organisation.
 * @return array{id:int,name:string,others:list<string>,network:bool,organisation:bool}
 */
function same_person_record( int $id, string $name, array $others = array(), bool $network = false, bool $organisation = false ): array {
	return compact( 'id', 'name', 'others', 'network', 'organisation' );
}

/**
 * The groups of some names, each written as "reason:1,2".
 *
 * @param mixed ...$people Names, or records.
 * @return list<string>
 */
function same_person_groups( ...$people ): array {
	foreach ( $people as $at => $person ) {
		if ( is_string( $person ) ) {
			$people[ $at ] = same_person_record( $at + 1, $person );
		}
	}
	return array_map(
		static fn( $group ) => $group['reason'] . ':' . implode( ',', $group['ids'] ),
		Free_Library_Same_Person::groups( array_values( $people ) )
	);
}

$same = array( 'same_name:1,2' );
same_person_assert( same_person_groups( 'Josiah Carter', 'josiah  carter' ) === $same, 'case and double spaces' );
same_person_assert( same_person_groups( 'Josiah Carter', 'Carter, Josiah' ) === $same, 'family name first' );
same_person_assert( same_person_groups( 'Zoë Ąbrowska-Lind', 'Zoe Abrowska Lind' ) === $same, 'accents and hyphens' );
same_person_assert( same_person_groups( 'J.E. Carter', 'J E Carter' ) === $same, 'dots' );
same_person_assert( same_person_groups( "Nora O\u{2019}Velde", "Nora O'Velde" ) === $same, 'apostrophes' );
same_person_assert( same_person_groups( 'やまだ がく', 'やまた かく' ) === array(), 'marks that tell names apart stay' );
same_person_assert( same_person_groups( '', '  ', '.' ) === array(), 'nothing is not a name' );

$other = array( 'other_name:1,2' );
same_person_assert( same_person_groups( same_person_record( 1, 'Oriel Vantongeren', array( 'Brother Tamsin' ) ), 'Brother Tamsin' ) === $other, 'another name is the name' );
same_person_assert( same_person_groups( same_person_record( 1, 'Oriel Vantongeren', array( 'Brother Tamsin' ) ), same_person_record( 2, 'Pell Ashgrove', array( 'brother tamsin' ) ) ) === $other, 'two share another name' );
same_person_assert( same_person_groups( same_person_record( 1, 'Pell Ashgrove', array( 'Pell Ashgrove' ) ), 'Wren Holloway' ) === array(), 'one\'s own name again' );

$initials = array( 'initials:1,2' );
same_person_assert( same_person_groups( 'J. Carter', 'Josiah Elm Carter' ) === $initials, 'an initial and two names' );
same_person_assert( same_person_groups( 'Carter, J. E.', 'Josiah Elm Carter' ) === $initials, 'two initials' );
same_person_assert( same_person_groups( 'Josiah E. Carter', 'Josiah Carter' ) === $initials, 'a middle initial' );
same_person_assert( same_person_groups( 'M. van der Holt', 'Maren van der Holt' ) === $initials, 'particles' );
same_person_assert( same_person_groups( 'M. Holt', 'Maren van der Holt' ) === array(), 'particles belong to the family name' );
same_person_assert( same_person_groups( 'J.-P. Delorme', 'Jean-Paul Delorme' ) === $initials, 'hyphenated given names' );
same_person_assert( same_person_groups( 'Al Fenwright', 'A. Fenwright' ) === $initials, 'a given name that is also a particle' );
same_person_assert( same_person_groups( 'John Carter', 'James Carter' ) === array(), 'two given names' );
same_person_assert( same_person_groups( 'John Carter', 'John Elm Carter' ) === array(), 'no initial anywhere' );
same_person_assert( same_person_groups( 'J. Elm Carter', 'Josiah Oak Carter' ) === array(), 'second names differ' );
same_person_assert( same_person_groups( 'Carter', 'J. Carter' ) === array(), 'no given name' );
same_person_assert( same_person_groups( 'J. Carter Jr.', 'Josiah Carter Sr.' ) === array(), 'father and son' );
same_person_assert( same_person_groups( 'J. Carter', 'Josiah Carter Jr.' ) === $initials, 'a suffix on one side' );
same_person_assert( same_person_groups( '李 明', '李 明华' ) === array(), 'one sign is not an initial' );
same_person_assert( same_person_groups( 'J. Carter', 'John Carter', 'James Carter' ) === array( 'initials:1,2,3' ), 'an initial that fits two' );
same_person_assert( same_person_groups( same_person_record( 1, 'J. Carter', array(), true ), same_person_record( 2, 'John Carter', array(), true ) ) === array(), 'two accounts' );
same_person_assert( same_person_groups( same_person_record( 1, 'J. Carter', array(), true ), 'John Carter' ) === $initials, 'one account' );
same_person_assert( same_person_groups( same_person_record( 1, 'John Carter', array(), true ), same_person_record( 2, 'John Carter', array(), true ) ) === $same, 'two accounts of one name are still asked about' );
same_person_assert( same_person_groups( same_person_record( 1, 'J. Lantern Press', array(), false, true ), same_person_record( 2, 'June Lantern Press', array(), false, true ) ) === array(), 'organisations have no initials' );
same_person_assert( same_person_groups( same_person_record( 1, 'Lantern Press', array(), false, true ), same_person_record( 2, 'lantern press', array(), false, true ) ) === $same, 'an organisation recorded twice' );

// The strongest reason names the group, and ids and groups keep the order given.
same_person_assert(
	same_person_groups(
		same_person_record( 9, 'J. Carter' ),
		same_person_record( 8, 'Wren Holloway' ),
		same_person_record( 7, 'Josiah Carter' ),
		same_person_record( 6, 'Wren Holloway' ),
		same_person_record( 5, 'Josiah Carter' )
	) === array( 'same_name:9,7,5', 'same_name:8,6' ),
	'strongest reason and order'
);
same_person_assert(
	same_person_groups(
		same_person_record( 1, 'J. Carter' ),
		same_person_record( 2, 'Josiah Carter', array( 'Elm' ) ),
		same_person_record( 3, 'Elm' )
	) === array( 'other_name:1,2,3' ),
	'another name outranks an initial'
);

// What is known of people brings them together, or keeps them apart.
$known = static fn( int $id, string $name, array $identifiers, bool $confirmed = false ): array => same_person_record( $id, $name ) + compact( 'identifiers', 'confirmed' );
same_person_assert(
	same_person_groups( $known( 1, 'Wren Holloway', array( 'viaf' => '7' ) ), $known( 2, 'Josiah Carter', array( 'viaf' => '7' ) ) ) === array( 'same_identifier:1,2' ),
	'one identifier, two names'
);
same_person_assert(
	same_person_groups( $known( 1, 'Josiah Carter', array( 'wikidata' => 'Q1' ) ), $known( 2, 'Josiah Carter', array( 'wikidata' => 'Q2' ) ) ) === array(),
	'two identifiers of one kind are two people'
);
same_person_assert(
	same_person_groups( $known( 1, 'Josiah Carter', array(), true ), $known( 2, 'Josiah Carter', array(), true ), $known( 3, 'Josiah Carter', array() ) ) === array( 'same_name:1,3' ),
	'two confirmed people stay two'
);
same_person_assert(
	same_person_groups(
		$known( 1, 'Josiah Carter', array( 'wikidata' => 'Q1', 'isni' => '1' ) ),
		$known( 2, 'Josiah Carter', array( 'wikidata' => 'Q2' ) ),
		$known( 3, 'Josiah Carter', array( 'isni' => '2' ) )
	) === array( 'same_name:2,3' ),
	'one who fits nobody does not keep the others apart'
);

// Many people, most in families of their own.
$many = array();
for ( $id = 1; $id <= 5000; $id++ ) {
	$family = 'Fam' . str_replace( range( 0, 9 ), range( 'a', 'j' ), (string) ( $id % 1700 ) );
	$many[] = same_person_record( $id, ( 0 === $id % 3 ? 'Q.' : 'Quill' . chr( 97 + $id % 26 ) ) . " {$family}" );
}
$started = hrtime( true );
$groups  = Free_Library_Same_Person::groups( $many );
same_person_assert( count( $groups ) > 0, 'the large set has groups' );
same_person_assert( ( hrtime( true ) - $started ) / 1e9 < 3.0, '5,000 people are grouped quickly' );
same_person_assert( count( array_merge( ...array_column( $groups, 'ids' ) ) ) === count( array_unique( array_merge( ...array_column( $groups, 'ids' ) ) ) ), 'nobody is in two groups' );

echo 'Same person tests passed (' . $GLOBALS['same_person_assertions'] . " assertions).\n";

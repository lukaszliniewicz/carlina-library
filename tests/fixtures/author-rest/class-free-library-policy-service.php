<?php
/**
 * Controlled metadata-policy outcomes for author contribution boundary tests.
 *
 * @package FreeLibraryTests
 */

if ( ! class_exists( 'Free_Library_Anonymous_Index_Query_Spec' ) ) {
	require_once dirname( __DIR__, 3 ) . '/free-library/includes/core/class-free-library-anonymous-index-query-spec.php';
}

/**
 * Observe the current-principal call without implementing canonical item policy.
 */
final class Free_Library_Policy_Service {
	/**
	 * People whom the account is not told of, or null when the database could not say.
	 *
	 * @var list<int>|null
	 */
	public static ?array $untold = array();

	/**
	 * Preserve the canonical anonymous-index authority used by existing cases.
	 *
	 * @param array<string,mixed> $params Existing anonymous index constraints.
	 * @return Free_Library_Anonymous_Index_Query_Spec Canonical query specification.
	 */
	public static function begin_anonymous_index_query( array $params = array() ) {
		return new Free_Library_Anonymous_Index_Query_Spec( $params );
	}

	/**
	 * Nobody has books of their own here, so librarians are told of everybody.
	 *
	 * @param string $authors The authors table, or its alias.
	 */
	public static function told_authors_sql( string $authors ): ?array {
		unset( $authors );
		return null;
	}

	/**
	 * So nobody is unknown to them. Who is, is for own-works.test.php and the rehearsal of accounts.
	 *
	 * @param list<int> $authors People.
	 * @param int       $item    Work that names them, or zero.
	 * @return list<int>|null
	 */
	public static function untold_authors( array $authors, int $item ): ?array {
		unset( $item );
		return null === self::$untold ? null : array_values( array_intersect( $authors, self::$untold ) );
	}

	/**
	 * The authors whom everybody reads; whom an account reads is for account-reach.test.php.
	 *
	 * @param string $authors Authors table.
	 * @return array{sql:string,query_params:array<int,mixed>}
	 */
	public static function authors_sql( string $authors ): array {
		return array(
			'sql'          => self::begin_anonymous_index_query()->author_exists_predicate( $authors ),
			'query_params' => array(),
		);
	}

	/**
	 * A statement that the database double knows; what it counts is for account-reach.test.php.
	 *
	 * @param list<int> $authors Only these people, or everybody when empty.
	 * @return array{sql:string,query_params:array<int,mixed>}|null
	 */
	public static function author_works_sql( array $authors = array() ): ?array {
		return self::$works_known ? array(
			'sql'          => 'SELECT author_id, works FROM counted_works WHERE author_id IN (' . implode( ',', array_fill( 0, count( $authors ), '%d' ) ) . ')',
			'query_params' => $authors,
		) : null;
	}

	/**
	 * Whether the works can be asked for.
	 *
	 * @var bool
	 */
	public static bool $works_known = true;

	/**
	 * Exact rows, token, principal and argument count observed for each entry.
	 *
	 * @var list<array>
	 */
	public static array $calls = array();
	/**
	 * Selected native decision by zero-based policy occurrence.
	 *
	 * @var array<int,mixed>
	 */
	public static array $decisions = array();
	/**
	 * Publication-state calls observed with the exact native item and principal.
	 *
	 * @var list<array{item:object,principal:int}>
	 */
	public static array $publication_calls = array();
	/**
	 * Selected finite dependency fault by zero-based policy occurrence.
	 *
	 * @var array<int,string>
	 */
	public static array $faults = array();

	/**
	 * Return only the selected fixed result for this canonical policy invocation.
	 *
	 * @param object $item Exact native containing-item row.
	 * @param string $token Existing empty metadata share token.
	 * @return mixed Selected policy decision.
	 * @throws RuntimeException For the selected policy failure.
	 */
	public static function decide_item_metadata_view( $item, $token ) {
		$index         = count( self::$calls );
		self::$calls[] = array(
			'item'      => $item,
			'token'     => $token,
			'principal' => get_current_user_id(),
			'arguments' => func_num_args(),
		);
		$fault         = self::$faults[ $index ] ?? '';
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private contribution policy detail' );
		}
		if ( 'global' === $fault ) {
			Author_Boundary_WPDB::bind_global_database( new Author_Boundary_WPDB() );
		}
		if ( 'principal' === $fault ) {
			$GLOBALS['author_current_user_id'] = get_current_user_id() + 1;
		}
		if ( 'editor' === $fault ) {
			$GLOBALS['author_editor'] = empty( $GLOBALS['author_editor'] );
		}
		if ( 'error' === $fault ) {
			$GLOBALS['wpdb']->last_error = 'private contribution policy diagnostic';
		}
		if ( 'malformed_error' === $fault ) {
			$GLOBALS['wpdb']->last_error = array( 'private malformed policy diagnostic' );
		}
		return array_key_exists( $index, self::$decisions ) ? self::$decisions[ $index ] : array( 'allowed' => true );
	}

	/**
	 * Keep published items visible and unpublished items visible only to editors.
	 *
	 * @param object $item Exact native containing-item row.
	 * @param int    $principal_id Current read principal.
	 * @return bool
	 */
	public static function allows_publication_state( $item, int $principal_id ): bool {
		self::$publication_calls[] = array(
			'item'      => $item,
			'principal' => $principal_id,
		);
		if ( 'publish' === (string) ( $item->status ?? '' ) ) {
			return true;
		}
		return $principal_id > 0 && ! empty( $GLOBALS['author_editor'] );
	}
}

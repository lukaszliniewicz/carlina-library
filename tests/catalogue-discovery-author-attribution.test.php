<?php
/**
 * Author-attribution parent visibility follows the main catalogue visibility.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
$GLOBALS['attribution_user_id'] = 0;
$GLOBALS['attribution_member']  = false;
$GLOBALS['attribution_editor']  = false;

/** Return the current fixture principal. */
function get_current_user_id(): int {
	return (int) $GLOBALS['attribution_user_id'];
}

/**
 * Return fixture defaults without loading WordPress.
 *
 * @param mixed $name     Option name.
 * @param mixed $fallback Fallback value.
 * @return mixed
 */
function get_option( $name, $fallback = false ) {
	unset( $name );
	return $fallback;
}

/**
 * Normalize fixture keys.
 *
 * @param mixed $value Candidate key.
 * @return string
 */
function sanitize_key( $value ): string {
	return (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

/**
 * Normalize fixture text.
 *
 * @param mixed $value Candidate text.
 * @return string
 */
function sanitize_text_field( $value ): string {
	return trim( (string) $value );
}

/**
 * Escape a fixture SQL value.
 *
 * @param mixed $value Candidate value.
 * @return string
 */
function esc_sql( $value ): string {
	return addslashes( (string) $value );
}

/**
 * Normalize a fixture non-negative integer.
 *
 * @param mixed $value Candidate value.
 * @return int
 */
function absint( $value ): int {
	return abs( (int) $value );
}

/** Return the configured member state. */
function free_library_current_user_has_member_access(): bool {
	return (bool) $GLOBALS['attribution_member'];
}

/** Return the configured editor state. */
function free_library_is_editor_or_admin(): bool {
	return (bool) $GLOBALS['attribution_editor'];
}

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- The isolated fixture supplies WordPress functions and their service doubles in one test file.
/** Finite database table resolver for the isolated fixture. */
final class Free_Library_Database {
	/** Return the finite database fixture. */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Return a deterministic table name.
	 *
	 * @param mixed $name Table suffix.
	 * @return string
	 */
	public function get_table_name( $name ): string {
		return 'wp_free_library_' . (string) $name;
	}
}

/** Finite SQL double for the marker scan. */
final class Author_Attribution_Test_DB {
	/**
	 * Last SQL error.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Return no marker rows.
	 *
	 * @param mixed $query SQL statement.
	 * @return array<int,object>
	 */
	public function get_results( $query ) {
		unset( $query );
		$this->last_error = '';
		return array();
	}

	/**
	 * Return an empty successful scalar result.
	 *
	 * @param mixed $query SQL statement.
	 * @return null
	 */
	public function get_var( $query ) {
		unset( $query );
		$this->last_error = '';
		return null;
	}

	/**
	 * Apply only the finite placeholder substitutions used by this fixture.
	 *
	 * @param mixed $query SQL template.
	 * @param mixed ...$args Substitution values.
	 * @return string
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $argument ) {
			$replacement = is_int( $argument ) ? (string) $argument : "'" . addslashes( (string) $argument ) . "'";
			$query       = preg_replace( '/%[ids]/', $replacement, (string) $query, 1 );
		}
		return (string) $query;
	}
}

/** Ready, action-aware host LMS gateway double. */
final class IARF_LMS_Library_Gateway {
	public const CONTRACT_VERSION = 1;

	/** Return the supported fixture contract version. */
	public static function contract_version(): int {
		return 1;
	}

	/** Return ready fixture authority metadata. */
	public static function readiness(): array {
		return array(
			'contract_version'     => 1,
			'ready'                => true,
			'status'               => 'ready',
			'reason'               => 'ready',
			'installed_db_version' => '1',
			'required_db_version'  => '1',
		);
	}

	/**
	 * Deny unused projection authority.
	 *
	 * @param mixed $course_id LMS course ID.
	 * @param mixed $action Projection action.
	 * @param mixed $user_id Principal ID.
	 * @return array<string,mixed>
	 */
	public static function authorize_projection( $course_id, $action, $user_id = null ) {
		unset( $action, $user_id );
		return array(
			'decision'  => 'deny',
			'reason'    => 'not_used',
			'course_id' => (int) $course_id,
		);
	}

	/**
	 * Return an unused canonical URL result.
	 *
	 * @param mixed $course_id LMS course ID.
	 * @param mixed $user_id Principal ID.
	 * @return array<string,mixed>
	 */
	public static function canonical_url( $course_id, $user_id = 0 ) {
		unset( $user_id );
		return array(
			'decision'  => 'deny',
			'reason'    => 'not_used',
			'course_id' => (int) $course_id,
			'url'       => '',
		);
	}
}
// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';

/**
 * Fail the isolated regression with a stable message.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message Failure description.
 * @return void
 */
function attribution_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Author attribution visibility failed: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emit only the local CLI regression failure.
	exit( 1 );
}

/**
 * Compile one discovery scope and return the parent-attribution predicate.
 *
 * @param int    $user_id Principal.
 * @param bool   $member  Member access.
 * @param bool   $editor  Editor authority.
 * @param string $token   Optional item share token.
 * @return array{sql:string,params:array<int,mixed>,all:array<int,string>,all_params:array<int,mixed>}
 */
function attribution_compile( int $user_id, bool $member, bool $editor, string $token = '' ): array {
	$GLOBALS['attribution_user_id'] = $user_id;
	$GLOBALS['attribution_member']  = $member;
	$GLOBALS['attribution_editor']  = $editor;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The actual scope reads this finite database double instead of WordPress or a live database.
	$GLOBALS['wpdb'] = new Author_Attribution_Test_DB();
	$params          = array( 'author' => 'Ada' );
	if ( '' !== $token ) {
		$params['share_token'] = $token;
	}
	$scope = new Free_Library_Catalogue_Discovery_Scope( $params );
	attribution_assert( $scope->is_valid(), 'the scope compiles' );
	$predicates = $scope->initial_predicates();
	$sql        = '';
	foreach ( $predicates['where'] as $clause ) {
		if ( false !== strpos( (string) $clause, 'p_author_parent' ) ) {
			$sql = (string) $clause;
		}
	}
	return array(
		'sql'        => $sql,
		'params'     => $predicates['query_params'],
		'all'        => $predicates['where'],
		'all_params' => $predicates['query_params'],
	);
}

// Visitor: the parent attribution has no principal-dependent branches.
$visitor = attribution_compile( 0, false, false );
attribution_assert( '' !== $visitor['sql'] && false === strpos( $visitor['sql'], 'sa_author' ), 'a visitor gets no shared-access branch' );

// Member: both the item grant and the named collection grant are visible.
$member = attribution_compile( 7, true, false );
attribution_assert( false !== strpos( $member['sql'], 'sa_author_parent' ), 'a member keeps the direct item grant branch' );
attribution_assert( false !== strpos( $member['sql'], "sa_author_collection.entity_type = 'collection'" ), 'a named collection grant is part of the parent visibility' );
attribution_assert( false !== strpos( $member['sql'], 'c_author_collection.author_id = p_author_parent.author_id' ), 'the collection grant keeps the same-author condition' );
attribution_assert( false !== strpos( $member['sql'], "c_author_collection.visibility = 'private'" ), 'the collection grant keeps the private condition' );
attribution_assert( false !== strpos( $member['sql'], 'c_author_collection.bp_group_id = 0' ), 'the collection grant keeps the non-group condition' );

// Named-grant member: the same member scope carries the grant exactly once.
$named = attribution_compile( 7, true, false );
attribution_assert( 1 === substr_count( $named['sql'], "sa_author_collection.entity_type = 'collection'" ), 'the named collection grant is compiled once' );
attribution_assert( $named['params'] === $member['params'], 'the collection grant adds one prepared principal in a stable order' );

// Every placeholder in the compiled predicates has its prepared value.
foreach ( array( 'visitor' => $visitor, 'member' => $member, 'named' => $named ) as $label => $compiled ) {
	$placeholders = 0;
	foreach ( $compiled['all'] as $clause ) {
		$placeholders += (int) preg_match_all( '/%[ds]/', (string) $clause );
	}
	attribution_assert( $placeholders === count( $compiled['all_params'] ), "{$label}: prepared values stay aligned with placeholders" );
}

// Editor: the structural relation is used and no viewer visibility is added.
$editor = attribution_compile( 9, true, true );
attribution_assert( '' !== $editor['sql'] && false === strpos( $editor['sql'], 'sa_author' ), 'an editor keeps the structural attribution relation' );

// Share tokens compare case-sensitively, unlike the column's collation (LIB-R-612).
$token_scope = attribution_compile( 7, true, false, 'AbC123' );
attribution_assert( false !== strpos( $token_scope['sql'], 'BINARY p_author_parent.sharing_token = BINARY %s' ), 'the parent token is compared case-sensitively' );
attribution_assert( false !== strpos( implode( "\n", $token_scope['all'] ), 'BINARY i.sharing_token = BINARY %s' ), 'the catalogue token is compared case-sensitively' );
attribution_assert( in_array( 'AbC123', $token_scope['params'], true ), 'the token is bound unchanged' );

// Drafts beside what is published: for editors, and for nobody else.
foreach ( array( array( 9, true, true ), array( 7, true, false ), array( 0, false, false ) ) as list( $user, $is_member, $is_editor ) ) {
	attribution_compile( $user, $is_member, $is_editor );
	$scope = new Free_Library_Catalogue_Discovery_Scope( array( 'status' => 'with_drafts' ) );
	$where = implode( "\n", $scope->initial_predicates()['where'] );
	attribution_assert( $scope->is_valid(), 'the scope with drafts compiles' );
	attribution_assert( str_contains( $where, "i.status IN ( 'publish', 'draft' )" ) === $is_editor, 'only an editor sees the drafts with the rest' );
	attribution_assert( str_contains( $where, "'draft'" ) === $is_editor && ( $is_editor || str_contains( $where, "i.status = 'publish'" ) ), 'anybody else sees what is published' );
}

echo "Author attribution visibility passed.\n";

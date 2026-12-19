<?php
/**
 * Current-principal and bearer-revocation regression using the real item policy.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'AUTH_SALT', 'synthetic-media-policy-auth-salt' );
$media_policy_arguments        = $argv ?? array();
$GLOBALS['media_policy_state'] = array(
	'current'        => 9,
	'users'          => array( 9, 17, 18 ),
	'approved'       => array(
		9  => true,
		17 => true,
		18 => true,
	),
	'roles'          => array( 9 => true ),
	'groups'         => array(),
	'options'        => array(
		'free_library_catalogue_visibility' => 'members_only',
		'free_library_access_visibility'    => 'members_only',
	),
	'provider_calls' => 0,
	'assertions'     => 0,
);

/**
 * Synthetic ambient principal.
 *
 * @return int
 */
function get_current_user_id(): int {
	return $GLOBALS['media_policy_state']['current']; }
/**
 * Synthetic login state.
 *
 * @return bool
 */
function is_user_logged_in(): bool {
	return get_current_user_id() > 0; }
/**
 * Return an existing synthetic WordPress account.
 *
 * @param int $id Exact requested account.
 * @return object|false
 * @throws RuntimeException On the selected synthetic account fault.
 */
function get_userdata( $id ) {
	if ( ! empty( $GLOBALS['media_policy_state']['user_throw'] ) ) {
		throw new RuntimeException( 'Synthetic account lookup refusal.' );
	}
	if ( ! empty( $GLOBALS['media_policy_state']['user_mismatch'] ) ) {
		return (object) array( 'ID' => 44 );
	}
	return in_array( $id, $GLOBALS['media_policy_state']['users'], true ) ? (object) array( 'ID' => $id ) : false; }
/**
 * Inspect only the supplied principal's passive role state.
 *
 * @param int    $id Explicit principal.
 * @param string $cap Fixed capability.
 * @return bool
 */
function user_can( $id, $cap ): bool {
	return in_array( $cap, array( 'edit_others_posts', 'manage_options' ), true ) && ! empty( $GLOBALS['media_policy_state']['roles'][ $id ] ); }
/**
 * Retain the implicit capability route.
 *
 * @param string $cap Fixed capability.
 * @return bool
 */
function current_user_can( $cap ): bool {
	return user_can( get_current_user_id(), $cap ); }
/**
 * Read one passive global policy option.
 *
 * @param string $key Fixed option key.
 * @param mixed  $fallback Existing fallback.
 * @return mixed
 */
function get_option( $key, $fallback = false ) {
	return $GLOBALS['media_policy_state']['options'][ $key ] ?? $fallback; }
/**
 * Read passive group membership through the real group adapter.
 *
 * @param int $id Explicit principal.
 * @param int $group Exact group.
 * @return bool
 */
function groups_is_user_member( $id, $group ): bool {
	return ! empty( $GLOBALS['media_policy_state']['groups'][ $id ][ $group ] ); }

if ( ! in_array( '--no-edit-helper', $media_policy_arguments, true ) ) {
	/**
	 * Emulate the existing explicit-principal editing boundary without I/O.
	 *
	 * @param object $item Current item.
	 * @param array  $groups Existing empty group input.
	 * @param int    $principal Signed positive issuing principal.
	 * @return bool|int Synthetic exact-result control.
	 * @throws RuntimeException On the selected synthetic editability fault.
	 */
	function free_library_user_can_edit_item( $item, $groups, $principal ) {
		$GLOBALS['media_policy_state']['edit_calls'][] = array( $item, $groups, $principal );
		if ( ! empty( $GLOBALS['media_policy_state']['edit_throw'] ) ) {
			throw new RuntimeException( 'Synthetic editability refusal.' );
		}
		return $GLOBALS['media_policy_state']['edit_result'] ?? ! empty( $GLOBALS['media_policy_state']['roles'][ $principal ] );
	}
}

if ( ! in_array( '--no-host', $media_policy_arguments, true ) ) {
	/**
	 * Emulate the optional host approval provider without I/O.
	 *
	 * @param int $id Explicit principal.
	 * @return bool
	 * @throws RuntimeException On the selected synthetic approval fault.
	 */
	function iarf_user_is_approved( $id ): bool {
		if ( ! empty( $GLOBALS['media_policy_state']['approval_throw'] ) ) {
			throw new RuntimeException( 'Synthetic approval refusal.' );
		}
		return ! empty( $GLOBALS['media_policy_state']['approved'][ $id ] ); }
}
if ( ! in_array( '--fallback-salt', $media_policy_arguments, true ) ) {
	/**
	 * Match the WordPress secure-auth salt route and fixture fallback.
	 *
	 * @param string $scheme Fixed requested domain.
	 * @return string
	 */
	function wp_salt( $scheme ): string {
		return 'secure_auth' === $scheme ? AUTH_SALT : ''; }
}

/** Fixed local table mapping, with no WordPress bootstrap or schema effects. */
final class Free_Library_Database {
	/**
	 * Return the passive native fixture value.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self(); }
	/**
	 * Return only the canonical tables selected by this item-policy boundary.
	 *
	 * @param string $kind Fixed table kind.
	 * @return string
	 * @throws RuntimeException On an unowned table request.
	 */
	public function get_table_name( $kind ): string {
		if ( ! in_array( $kind, array( 'shared_access', 'collections', 'collection_relationships' ), true ) ) {
			throw new RuntimeException( 'Unexpected policy table.' );
		}
		return 'wp_free_library_' . $kind;
	}
}

/** Acknowledged SELECT/last_result emulation; never a mocked policy decision. */
final class Media_Policy_DB {
	/**
	 * Fresh native diagnostic or selected malformed fault.
	 *
	 * @var mixed
	 */
	public $last_error = '';
	/**
	 * Exact native rows retained even after a refused query.
	 *
	 * @var mixed
	 */
	public $last_result = array();
	/**
	 * Current native diagnostic privacy.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/**
	 * Exact prepared bindings.
	 *
	 * @var array<string,array{kind:string,args:array}>
	 */
	public array $prepared = array();
	/**
	 * Shared finite faults by operation.
	 *
	 * @var array<string,array<int,string>>
	 */
	public array $faults = array();
	/**
	 * Shared operation counts.
	 *
	 * @var array<string,int>
	 */
	public array $calls = array();
	/**
	 * Native suppression observations.
	 *
	 * @var list<bool>
	 */
	public array $privacy = array();
	/**
	 * Direct named grant on item41 for principal18.
	 *
	 * @var bool
	 */
	public bool $item_grant = false;
	/**
	 * Named collection grant for principal18.
	 *
	 * @var bool
	 */
	public bool $collection_grant = false;
	/**
	 * Current group bindings.
	 *
	 * @var list<int|string>
	 */
	public array $groups = array();
	/**
	 * Current synthetic collection state.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $collections = array();
	/**
	 * Select an exact native result shape.
	 *
	 * @var bool
	 */
	public bool $override_rows = false;
	/**
	 * Exact overridden last_result.
	 *
	 * @var mixed
	 */
	public $rows = null;
	/**
	 * Select an exact native acknowledgement.
	 *
	 * @var bool
	 */
	public bool $override_count = false;
	/**
	 * Exact overridden SELECT acknowledgement.
	 *
	 * @var mixed
	 */
	public $count = null;
	/**
	 * Attempted writes, which this policy never owns.
	 *
	 * @var int
	 */
	public int $writes = 0;
	/**
	 * The next suppression operation restores an admitted read.
	 *
	 * @var bool
	 */
	private bool $restoring = false;

	/**
	 * Apply one shared finite native fault at the selected operation.
	 *
	 * @param string $point Fixed operation.
	 * @return string Selected fault.
	 * @throws RuntimeException On the explicit native throw.
	 */
	private function fault( string $point ): string {
		$this->calls[ $point ] = ( $this->calls[ $point ] ?? 0 ) + 1;
		$this->privacy[]       = $this->suppressed;
		$mode                  = $this->faults[ $point ][ $this->calls[ $point ] ] ?? '';
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'Synthetic private native detail.' ); }
		if ( 'error' === $mode ) {
			$this->last_error = 'Synthetic private diagnostic.'; }
		if ( 'malformed_error' === $mode ) {
			$this->last_error = array( 'Synthetic malformed diagnostic.' ); }
		if ( 'global' === $mode ) {
			$GLOBALS['wpdb'] = new self();
		}
		return $mode;
	}

	/**
	 * Preserve native boolean admission/restoration with finite faults.
	 *
	 * @param bool $value Requested privacy.
	 * @return mixed Exact native prior state or selected malformed result.
	 */
	public function suppress_errors( bool $value ) {
		if ( $this->restoring ) {
			$this->restoring = false;
			$mode            = $this->fault( 'restore' );
		} else {
			$mode = $this->fault( 'admit' );
		}
		$previous         = $this->suppressed;
		$this->suppressed = $value;
		return 'malformed' === $mode ? null : $previous;
	}

	/**
	 * Admit only the exact class-owned SELECT templates and native placeholders.
	 *
	 * @param string $query Fixed template.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Emitted SQL or finite native prepare fault.
	 * @throws RuntimeException For an unexpected template.
	 */
	public function prepare( $query, ...$args ) {
		$this->restoring = true;
		$mode            = $this->fault( 'prepare' );
		if ( 'false' === $mode ) {
			return false; }
		if ( 'empty' === $mode ) {
			return ''; }
		if ( 'whitespace' === $mode ) {
			return ' '; }
		if ( 'malformed' === $mode ) {
			return array(); }
		$templates = array(
			"SELECT 1 AS can_access FROM %i WHERE entity_type = 'item' AND entity_id = %d AND user_id = %d LIMIT 1" => 'item_grant',
			'SELECT DISTINCT c.bp_group_id FROM %i c JOIN %i cr ON c.id = cr.collection_id WHERE cr.item_id = %d AND c.bp_group_id > 0' => 'groups',
			"SELECT c.id, c.sharing_token FROM %i c JOIN %i cr ON cr.collection_id = c.id WHERE cr.item_id = %d AND c.sharing_token = %s AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1" => 'collection_token',
			"SELECT c.id, c.sharing_token FROM %i c JOIN %i cr ON cr.collection_id = c.id WHERE cr.item_id = %d AND c.id = %d AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1" => 'collection_id',
			"SELECT 1 AS can_access FROM %i sa JOIN %i c ON c.id = sa.entity_id JOIN %i cr ON cr.collection_id = c.id WHERE sa.entity_type = 'collection' AND sa.user_id = %d AND cr.item_id = %d AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1" => 'collection_grant',
		);
		if ( ! isset( $templates[ $query ] ) ) {
			throw new RuntimeException( 'Unexpected policy SELECT template.' ); }
		$kind                   = $templates[ $query ];
		$index                  = 0;
		$sql                    = preg_replace_callback(
			'/%[ids]/',
			static function ( array $parts ) use ( $args, &$index ): string {
				$value = $args[ $index++ ];
				return '%i' === $parts[0] ? '`' . str_replace( '`', '``', (string) $value ) . '`' : ( '%d' === $parts[0] ? (string) $value : "'" . addslashes( (string) $value ) . "'" );
			},
			$query
		);
		$this->prepared[ $sql ] = array(
			'kind' => $kind,
			'args' => $args,
		);
		return $sql;
	}

	/**
	 * Execute exactly one acknowledged SELECT and expose its actual row image.
	 *
	 * @param string $sql Prepared SQL.
	 * @return mixed Exact native acknowledgement, including finite fault values.
	 */
	public function query( $sql ) {
		$mode = $this->fault( 'query' );
		if ( 'false' === $mode ) {
			return false; } // Deliberately before flush.
		if ( ! isset( $this->prepared[ $sql ] ) ) {
			++$this->writes;
			return false; }
		$binding = $this->prepared[ $sql ];
		$kind    = $binding['kind'];
		$args    = $binding['args'];
		$rows    = array();
		if ( 'item_grant' === $kind && 41 === $args[1] && 18 === $args[2] && $this->item_grant ) {
			$rows[] = (object) array( 'can_access' => '1' );
		} elseif ( 'groups' === $kind ) {
			$rows = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $this->groups );
		} elseif ( in_array( $kind, array( 'collection_grant', 'collection_token', 'collection_id' ), true ) ) {
			foreach ( $this->collections as $id => $collection ) {
				$grant     = 'collection_grant' === $kind;
				$item_id   = $args[ $grant ? 4 : 2 ];
				$author_id = $args[ $grant ? 5 : 4 ];
				if ( ! in_array( $item_id, $collection['items'], true ) || $author_id !== $collection['author_id'] || 'private' !== $collection['visibility'] || 0 !== $collection['bp_group_id'] ) {
					continue; }
				if ( $grant ) {
					if ( 18 === $args[3] && $this->collection_grant ) {
						$rows[] = (object) array( 'can_access' => 1 );
						break; }
				} elseif ( 'collection_token' === $kind || 'collection_id' === $kind ) {
					$parts = 'collection_id' === $kind ? $id === $args[3] : 0 === strcasecmp( $collection['sharing_token'], $args[3] );
					if ( $parts ) {
						$rows[] = (object) array(
							'id'            => (string) $id,
							'sharing_token' => $collection['sharing_token'],
						);
						break; }
				}
			}
		}
		$this->last_result = $this->override_rows ? $this->rows : $rows;
		return $this->override_count ? $this->count : count( $rows );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';

/**
 * Require one behavioral invariant without emitting private values.
 *
 * @param bool   $condition Actual behavior.
 * @param string $label Finite public fixture label.
 * @return void
 */
function media_policy_assert( bool $condition, string $label ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'Media capability policy regression failed: ' . $label . "\n" );
		exit( 1 ); }
	++$GLOBALS['media_policy_state']['assertions'];
}
/**
 * Bind one synthetic database without changing the current principal.
 *
 * @param Media_Policy_DB $db Owned fake driver.
 * @return void
 */
function media_policy_bind( Media_Policy_DB $db ): void {
	$GLOBALS['wpdb'] = $db;
}
/**
 * Current ordinary private item.
 *
 * @return stdClass
 */
function media_policy_item(): stdClass {
	return (object) array(
		'id'            => 41,
		'author_id'     => 17,
		'visibility'    => 'private',
		'status'        => 'publish',
		'parent_id'     => 0,
		'sharing_token' => '',
		'access_level'  => 'default',
		'lms_mode'      => 0,
		'extra_data'    => array(),
	);
}
/**
 * Owned database with one eligible direct collection.
 *
 * @return Media_Policy_DB
 */
function media_policy_collection_db(): Media_Policy_DB {
	$db                  = new Media_Policy_DB();
	$db->collections[73] = array(
		'author_id'     => 17,
		'visibility'    => 'private',
		'bp_group_id'   => 0,
		'sharing_token' => 'Synthetic-Collection-Secret',
		'items'         => array( 41 ),
	);
	return $db;
}
/**
 * Obtain a signed-principal reproof using the real policy.
 *
 * @param stdClass $item Current item.
 * @param mixed    $principal Exact signed principal.
 * @param string   $action Fixed media operation.
 * @return bool
 */
function media_policy_principal_allow( stdClass $item, $principal, string $action = 'reader' ): bool {
	$decision = Free_Library_Policy_Service::decide_media_capability( $item, $action, $principal, array( 'kind' => 'principal' ) );
	media_policy_assert( 9 === get_current_user_id(), 'Explicit policy never mutates the ambient principal.' );
	return $decision['allowed'];
}

// Unpublished reader proof is separate from ordinary public content policy.
$draft                                       = media_policy_item();
$draft->status                               = 'draft';
$draft->visibility                           = 'public';
$draft->access_level                         = 'public';
$principal_context                           = array( 'kind' => 'principal' );
$GLOBALS['media_policy_state']['roles'][18]  = true;
$GLOBALS['media_policy_state']['edit_calls'] = array();
$has_edit_helper                             = function_exists( 'free_library_user_can_edit_item' );
$draft_decision                              = Free_Library_Policy_Service::decide_media_capability( $draft, 'reader', 18, $principal_context );
media_policy_assert( $has_edit_helper === $draft_decision['allowed'], 'Public draft reader requires a currently editable signed principal and an available helper.' );
if ( $has_edit_helper ) {
	media_policy_assert( array( $draft, array(), 18 ) === end( $GLOBALS['media_policy_state']['edit_calls'] ), 'Draft editing receives the current item, empty groups and exact positive signed principal.' );
}
$GLOBALS['media_policy_state']['roles'][18] = false;
media_policy_assert( Free_Library_Policy_Service::decide_item_content_read( $draft, '', 18 )['allowed'] && ! media_policy_principal_allow( $draft, 18 ), 'Role loss revokes draft reader access while ordinary public content policy still allows.' );
$before = count( $GLOBALS['media_policy_state']['edit_calls'] );
media_policy_assert( ! media_policy_principal_allow( $draft, 0 ) && count( $GLOBALS['media_policy_state']['edit_calls'] ) === $before, 'Ambient editor cannot rescue signed anonymous draft access or cause a zero-principal helper call.' );
$GLOBALS['media_policy_state']['roles'][18] = true;
$GLOBALS['media_policy_state']['users']     = array( 9, 17 );
media_policy_assert( ! media_policy_principal_allow( $draft, 18 ), 'A deleted issuing account cannot retain draft reader access.' );
$GLOBALS['media_policy_state']['users'] = array( 9, 17, 18 );
foreach ( array( 'user_throw', 'user_mismatch' ) as $fault ) {
	$GLOBALS['media_policy_state'][ $fault ] = true;
	media_policy_assert( ! media_policy_principal_allow( $draft, 18 ), 'Unavailable or mismatching current account fails draft reader proof finitely.' );
	$GLOBALS['media_policy_state'][ $fault ] = false;
}
if ( function_exists( 'iarf_user_is_approved' ) ) {
	$GLOBALS['media_policy_state']['approved'][18] = false;
	media_policy_assert( ! media_policy_principal_allow( $draft, 18 ), 'Approval revocation removes draft reader authority.' );
	$GLOBALS['media_policy_state']['approved'][18]   = true;
	$GLOBALS['media_policy_state']['approval_throw'] = true;
	media_policy_assert( ! media_policy_principal_allow( $draft, 18 ), 'Throwing approval authority refuses draft reader access finitely.' );
	$GLOBALS['media_policy_state']['approval_throw'] = false;
}
if ( $has_edit_helper ) {
	$GLOBALS['media_policy_state']['edit_result'] = 1;
	media_policy_assert( ! media_policy_principal_allow( $draft, 18 ), 'Truthy nonboolean editing acknowledgment cannot authorize a draft reader.' );
	unset( $GLOBALS['media_policy_state']['edit_result'] );
	$GLOBALS['media_policy_state']['edit_throw'] = true;
	media_policy_assert( ! media_policy_principal_allow( $draft, 18 ), 'Throwing editing authority returns a finite redacted draft denial.' );
	$GLOBALS['media_policy_state']['edit_throw'] = false;
}
$draft->visibility    = 'private';
$draft->sharing_token = 'Synthetic-Draft-Link';
$draft_context        = Free_Library_Policy_Service::media_capability_context( $draft, $draft->sharing_token );
media_policy_assert( 'item_link' === $draft_context['kind'] && Free_Library_Policy_Service::decide_media_capability( $draft, 'reader', 18, $draft_context )['allowed'] === $has_edit_helper, 'A live draft link retains anonymous content proof while separately rechecking its signed editor.' );
$GLOBALS['media_policy_state']['roles'][18] = false;
$draft_denied                               = Free_Library_Policy_Service::decide_media_capability( $draft, 'reader', 18, $draft_context );
media_policy_assert( false === $draft_denied['allowed'] && 'media_capability_context_invalid' === $draft_denied['reason']['code'], 'Draft link cannot retain a revoked editor through ambient authority.' );
$before = count( $GLOBALS['media_policy_state']['edit_calls'] );
media_policy_assert( Free_Library_Policy_Service::decide_media_capability( $draft, 'cover', 0, $draft_context )['allowed'] && count( $GLOBALS['media_policy_state']['edit_calls'] ) === $before, 'Cover keeps its existing link policy without the publication gate.' );
media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $draft, 'download', 0, $draft_context )['allowed'] && count( $GLOBALS['media_policy_state']['edit_calls'] ) === $before, 'A download capability for an unpublished item is refused when its signed issuer is anonymous and may not edit the item.' );
$draft->status = 'publish';
media_policy_assert( Free_Library_Policy_Service::decide_media_capability( $draft, 'reader', 0, $draft_context )['allowed'], 'Published readers retain current link policy without draft editing authority.' );
media_policy_assert( 9 === get_current_user_id(), 'Draft proof never rebinds the ambient user.' );
foreach ( $GLOBALS['media_policy_state']['edit_calls'] as $call ) {
	media_policy_assert( 18 === $call[2] && array() === $call[1], 'Every draft editability call uses the signed positive principal, never selected anonymous link authority.' );
}

// The publication-state helper behind the reader and download capability gates.
$draft->status                         = 'draft';
$draft->visibility                     = 'public';
$draft->access_level                   = 'public';
$GLOBALS['media_policy_state']['roles'][18] = true;
$published_for_gate                    = clone $draft;
$published_for_gate->status            = 'publish';
media_policy_assert( Free_Library_Policy_Service::allows_publication_state( $published_for_gate, 0 ) && Free_Library_Policy_Service::allows_publication_state( $published_for_gate, 17 ), 'A published item passes the publication gate for anonymous and member principals.' );
media_policy_assert( ! Free_Library_Policy_Service::allows_publication_state( $draft, 0 ), 'An unpublished item is denied to an anonymous principal.' );
media_policy_assert( ! Free_Library_Policy_Service::allows_publication_state( $draft, 17 ), 'An unpublished item is denied to an ordinary member who may not edit it.' );
media_policy_assert( $has_edit_helper === Free_Library_Policy_Service::allows_publication_state( $draft, 18 ), 'An unpublished item passes for an approved editor who may edit it when the edit helper is available, and is denied without it.' );
if ( $has_edit_helper && function_exists( 'iarf_user_is_approved' ) ) {
	$GLOBALS['media_policy_state']['edit_result'] = true;
	media_policy_assert( Free_Library_Policy_Service::allows_publication_state( $draft, 17 ), 'An unpublished item passes for its approved owner when the edit boundary allows that owner.' );
	$GLOBALS['media_policy_state']['approved'][17] = false;
	media_policy_assert( ! Free_Library_Policy_Service::allows_publication_state( $draft, 17 ), 'An unpublished item is denied to an unapproved owner.' );
	$GLOBALS['media_policy_state']['approved'][17] = true;
	unset( $GLOBALS['media_policy_state']['edit_result'] );
}
$owned_draft                           = clone $draft;
$owned_draft->lms_mode                 = 1;
$owned_draft->extra_data               = array(
	'lms_course_id'   => 52,
	'lms_sync_mode'   => 'owned',
	'lms_entity_type' => 'course',
);
media_policy_assert( ! Free_Library_Policy_Service::allows_publication_state( $owned_draft, 9 ), 'An unpublished owned projection is denied even for an administrator.' );
$ambiguous_draft                       = clone $owned_draft;
$ambiguous_draft->extra_data['lms_sync_mode'] = '';
media_policy_assert( ! Free_Library_Policy_Service::allows_publication_state( $ambiguous_draft, 9 ), 'An unpublished ambiguous projection is denied even for an administrator.' );
$draft->visibility                     = 'private';
$draft_link_context                    = Free_Library_Policy_Service::media_capability_context( $draft, $draft->sharing_token );
media_policy_assert( 'item_link' === $draft_link_context['kind'] && $has_edit_helper === Free_Library_Policy_Service::decide_media_capability( $draft, 'download', 18, $draft_link_context )['allowed'], 'A download capability for an unpublished item verifies in item-link context when its signed issuer may edit the item and the edit helper is available.' );
media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $draft, 'download', 17, $draft_link_context )['allowed'], 'A download capability for an unpublished item is refused in item-link context when its signed issuer is an ordinary member.' );
$collection_db                         = media_policy_collection_db();
media_policy_bind( $collection_db );
$collection_item                       = clone $draft;
$collection_item->status               = 'publish';
$collection_item->sharing_token        = '';
$collection_context                    = Free_Library_Policy_Service::media_capability_context( $collection_item, $collection_db->collections[73]['sharing_token'] );
media_policy_assert( 'collection_link' === $collection_context['kind'], 'Collection provenance is captured while the item is published.' );
$collection_item->status               = 'draft';
media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $collection_item, 'download', 17, $collection_context )['allowed'], 'A download capability for an unpublished item is refused in collection-link context when its signed issuer is an ordinary member.' );
media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $collection_item, 'download', 18, $collection_context )['allowed'], 'A download capability for an unpublished item is refused in collection-link context even for an editor because existing collection provenance requires a published item.' );
$GLOBALS['media_policy_state']['roles'][18] = false;

$db = new Media_Policy_DB();
media_policy_bind( $db );
$item = media_policy_item();
media_policy_assert( Free_Library_Policy_Service::decide_item_content_read( $item )['allowed'], 'Implicit editor authority is unchanged.' );
media_policy_assert( ! media_policy_principal_allow( $item, 0 ), 'Explicit anonymous cannot borrow ambient editor authority.' );
media_policy_assert( media_policy_principal_allow( $item, 17 ), 'Explicit approved owner is recognized.' );
media_policy_assert( ! media_policy_principal_allow( $item, 18 ) && ! media_policy_principal_allow( $item, 44 ), 'Different and absent principals do not inherit ambient ownership.' );
foreach ( array( true, false, '17', -1, 17.0, null, array(), (string) PHP_INT_MAX . '0' ) as $invalid ) {
	media_policy_assert( ! media_policy_principal_allow( $item, $invalid ), 'Malformed signed principal never falls back.' );
}
$db->item_grant = true;
media_policy_assert( media_policy_principal_allow( $item, 18 ), 'A current direct named grant authorizes.' );
$db->item_grant = false;
media_policy_assert( ! media_policy_principal_allow( $item, 18 ), 'Removing a direct named grant revokes the credential.' );
$db = media_policy_collection_db();
media_policy_bind( $db );
$db->collection_grant = true;
media_policy_assert( media_policy_principal_allow( $item, 18 ), 'A current named collection grant authorizes.' );
$db->collection_grant = false;
media_policy_assert( ! media_policy_principal_allow( $item, 18 ), 'Removing the collection grant revokes its authority.' );
$db->groups                                      = array( '83' );
$GLOBALS['media_policy_state']['groups'][18][83] = true;
media_policy_assert( media_policy_principal_allow( $item, 18 ), 'Fresh group binding and explicit membership authorize.' );
$GLOBALS['media_policy_state']['groups'][18][83] = false;
media_policy_assert( ! media_policy_principal_allow( $item, 18 ), 'Group membership revocation is current.' );
$GLOBALS['media_policy_state']['roles'][18] = true;
media_policy_assert( media_policy_principal_allow( $item, 18 ), 'An approved explicit editor has local role authority.' );
$GLOBALS['media_policy_state']['roles'][18] = false;
media_policy_assert( ! media_policy_principal_allow( $item, 18 ), 'Role revocation removes local editor authority.' );
if ( function_exists( 'iarf_user_is_approved' ) ) {
	$GLOBALS['media_policy_state']['approved'][17] = false;
	media_policy_assert( ! media_policy_principal_allow( $item, 17 ), 'Approval revocation removes ownership authority.' );
	$GLOBALS['media_policy_state']['approved'][17] = true;
}

$item->sharing_token = 'Synthetic-Item-Secret';
$context             = Free_Library_Policy_Service::media_capability_context( $item, $item->sharing_token );
$expected            = hash_hmac( 'sha256', json_encode( array( 'item', 41, $item->sharing_token ) ), hash( 'sha256', 'free-library-media-share-context|' . AUTH_SALT, true ) );
media_policy_assert(
	array(
		'kind'     => 'item_link',
		'revision' => $expected,
	) === $context,
	'Direct provenance uses the exact separate keyed domain.'
);
media_policy_assert( Free_Library_Policy_Service::decide_media_capability( $item, 'download', 18, $context )['allowed'], 'Live direct link reproves anonymous download authority.' );
media_policy_assert( array( 'kind' => 'principal' ) === Free_Library_Policy_Service::media_capability_context( $item, strtolower( $item->sharing_token ) ), 'Direct link matching is byte-exact.' );
$item->sharing_token = 'Rotated-Item-Secret';
media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $item, 'reader', 9, $context )['allowed'], 'A rotated item secret cannot borrow the issuer editor role.' );
$item->sharing_token = '';
media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $item, 'reader', 9, $context )['allowed'], 'A removed item secret denies its old provenance.' );

$db = media_policy_collection_db();
media_policy_bind( $db );
$secret  = $db->collections[73]['sharing_token'];
$context = Free_Library_Policy_Service::media_capability_context( $item, $secret );
media_policy_assert( 'collection_link' === $context['kind'] && 73 === $context['collection_id'] && 64 === strlen( $context['revision'] ), 'Collection provenance carries an exact native ID and opaque revision.' );
media_policy_assert( Free_Library_Policy_Service::decide_media_capability( $item, 'reader', 18, $context )['allowed'], 'Live inherited link authorizes without ambient account authority.' );
media_policy_assert( array( 'kind' => 'principal' ) === Free_Library_Policy_Service::media_capability_context( $item, strtolower( $secret ) ), 'SQL collation match cannot replace byte-exact collection possession.' );
foreach ( array(
	'sharing_token' => 'Rotated-Collection-Secret',
	'items'         => array(),
	'author_id'     => 18,
	'visibility'    => 'public',
	'bp_group_id'   => 83,
) as $field => $changed ) {
	$before                        = $db->collections[73][ $field ];
	$db->collections[73][ $field ] = $changed;
	media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $item, 'reader', 9, $context )['allowed'], 'Collection token/membership/owner/visibility/group drift revokes provenance.' );
	$db->collections[73][ $field ] = $before;
}
foreach ( array(
	'status'     => 'draft',
	'parent_id'  => 4,
	'author_id'  => 18,
	'visibility' => 'public',
) as $field => $changed ) {
	$before         = $item->{$field};
	$item->{$field} = $changed;
	media_policy_assert( ! Free_Library_Policy_Service::decide_media_capability( $item, 'reader', 9, $context )['allowed'], 'Current item eligibility is rechecked for inherited provenance.' );
	$item->{$field} = $before;
}
$db->collections[73]['sharing_token'] = '0';
$item->sharing_token                  = '0';
$zero_context                         = Free_Library_Policy_Service::media_capability_context( $item, '0' );
media_policy_assert( 'collection_link' === $zero_context['kind'] && Free_Library_Policy_Service::decide_media_capability( $item, 'download', 0, $zero_context )['allowed'], 'Inherited collection string zero retains its distinct existing item-access parity.' );
$db->collections = array();
media_policy_assert( array( 'kind' => 'principal' ) === Free_Library_Policy_Service::media_capability_context( $item, '0' ) && ! Free_Library_Policy_Service::decide_item_content_read( $item, '0', 0 )['allowed'], 'Direct item string zero remains falsey and never becomes a direct bearer.' );
$item->sharing_token = '';
foreach ( array(
	array( 'kind' => 'unknown' ),
	array(
		'kind'    => 'principal',
		'allowed' => true,
	),
	array(
		'kind'     => 'item_link',
		'revision' => 'bad',
	),
	array(
		'kind'          => 'collection_link',
		'collection_id' => '73',
		'revision'      => str_repeat( 'a', 64 ),
	),
	null,
) as $bad_context ) {
	$decision = Free_Library_Policy_Service::decide_media_capability( $item, 'reader', 9, $bad_context );
	media_policy_assert( false === $decision['allowed'] && 'media_capability_context_invalid' === $decision['reason']['code'], 'Unknown or malformed provenance has one redacted canonical denial.' );
}
media_policy_assert( ! str_contains( json_encode( array( $context, $decision ) ), $secret ) && ! array_key_exists( 'allowed', $context ), 'Contexts and decisions do not serialize secrets or a persisted allow.' );

// One shared finite native fault matrix, with no caller cross-product.
$reader        = new ReflectionMethod( Free_Library_Policy_Service::class, 'read_item_access_rows' );
$native_faults = array( array( 'admit', 'malformed' ), array( 'prepare', 'false' ), array( 'prepare', 'empty' ), array( 'prepare', 'whitespace' ), array( 'prepare', 'malformed' ), array( 'prepare', 'throw' ), array( 'prepare', 'error' ), array( 'prepare', 'global' ), array( 'query', 'false' ), array( 'query', 'throw' ), array( 'query', 'malformed_error' ), array( 'query', 'global' ), array( 'restore', 'malformed' ), array( 'restore', 'throw' ), array( 'restore', 'error' ), array( 'restore', 'global' ) );
foreach ( $native_faults as [ $point, $fault ] ) {
	$db                      = new Media_Policy_DB();
	$db->item_grant          = true;
	$db->last_result         = array( (object) array( 'can_access' => '1' ) );
	$db->faults[ $point ][1] = $fault;
	media_policy_bind( $db );
	$result = $reader->invoke( null, 'item_grant', 41, 0, 18 );
	media_policy_assert( false === $result && 0 === $db->writes, 'Every required native protocol fault refuses authority.' );
	if ( 'error' === $fault && 'prepare' === $point ) {
		media_policy_assert( 'Synthetic private diagnostic.' === $db->last_error && false === $db->suppressed, 'Consumed native string diagnostic is preserved after the separately fresh suppression-restoration check.' );
	}
	if ( 'global' === $fault ) {
		media_policy_assert( 0 === $GLOBALS['wpdb']->writes && array() === $GLOBALS['wpdb']->calls, 'Replacement global receives no original reader cleanup.' ); }
	if ( 'query' === $point && 'false' === $fault ) {
		media_policy_assert( '1' === $db->last_result[0]->can_access, 'Refused native query retained a truthy stale row and was still denied.' ); }
}
foreach ( array( true, false, null, 1.0, '1', -1, 2 ) as $ack ) {
	$db                 = new Media_Policy_DB();
	$db->item_grant     = true;
	$db->override_count = true;
	$db->count          = $ack;
	media_policy_bind( $db );
	media_policy_assert( false === $reader->invoke( null, 'item_grant', 41, 0, 18 ), 'Only exact native integer counts can admit a bounded grant result.' );
}
foreach ( array( null, (object) array(), array( 1 => (object) array( 'can_access' => 1 ) ), array( array( 'can_access' => 1 ) ), array( (object) array( 'can_access' => true ) ), array( (object) array( 'can_access' => 2 ) ), array( (object) array( 'other' => 1 ) ), array( (object) array( 'can_access' => 1 ), (object) array( 'can_access' => 1 ) ) ) as $rows ) {
	$db                = new Media_Policy_DB();
	$db->item_grant    = true;
	$db->override_rows = true;
	$db->rows          = $rows;
	media_policy_bind( $db );
	media_policy_assert( false === $reader->invoke( null, 'item_grant', 41, 0, 18 ), 'Dense exact native row shape and literal grant projection are required.' );
}
$db = new Media_Policy_DB();
media_policy_bind( $db );
media_policy_assert( array() === $reader->invoke( null, 'item_grant', 41, 0, 18 ) && false === $db->suppressed, 'Clean zero-row native absence remains distinct from an unavailable read.' );
$db->groups = array( '83', '84', '85' );
media_policy_assert( array( array( 'bp_group_id' => 83 ), array( 'bp_group_id' => 84 ), array( 'bp_group_id' => 85 ) ) === $reader->invoke( null, 'groups', 41 ), 'Groups preserve valid string IDs and their existing unbounded output cardinality.' );
foreach ( array( '083', '0', (string) PHP_INT_MAX . '0', true ) as $bad_id ) {
	$db->groups = array( $bad_id );
	media_policy_assert( false === $reader->invoke( null, 'groups', 41 ), 'Malformed or overflowing group identifiers cannot supply authority.' );
}
$db                     = media_policy_collection_db();
$db->faults['query'][1] = 'false';
media_policy_bind( $db );
media_policy_assert( null === Free_Library_Policy_Service::media_capability_context( $item, 'Unmatched-Bearer' ), 'Unavailable required provenance read cannot become principal provenance.' );

$owned             = clone $item;
$owned->lms_mode   = 1;
$owned->extra_data = array(
	'lms_course_id'   => 52,
	'lms_sync_mode'   => 'owned',
	'lms_entity_type' => 'course',
);
media_policy_assert( ! media_policy_principal_allow( $owned, 9 ) && array( 'kind' => 'principal' ) === Free_Library_Policy_Service::media_capability_context( $owned, 'Any-Bearer' ), 'Missing optional LMS gateway denies before ambient role shortcuts and admits only principal provenance.' );
if ( ! class_exists( 'IARF_LMS_Library_Gateway', false ) ) {
	/** Passive host gateway contract used only through the real LMS adapter. */
	final class IARF_LMS_Library_Gateway {
		const CONTRACT_VERSION = 1;
		/**
		 * Return the passive native fixture value.
		 *
		 * @return int
		 */
		public static function contract_version(): int {
			return 1; }
		/**
		 * Return the passive native fixture value.
		 *
		 * @return array
		 */
		public static function readiness(): array {
			return array(
				'contract_version'     => 1,
				'ready'                => true,
				'status'               => 'ready',
				'reason'               => 'ready',
				'installed_db_version' => '1',
				'required_db_version'  => '1',
			); }
		/**
		 * Return a passive explicit-principal gateway result.
		 *
		 * @param int    $course Exact course.
		 * @param string $action Exact projection action.
		 * @param int    $principal Explicit principal.
		 * @return array
		 */
		public static function authorize_projection( $course, $action, $principal = null ): array {
			$GLOBALS['media_policy_gateway_calls'][] = array( $course, $action, $principal );
			return array(
				'decision'              => $GLOBALS['media_policy_gateway_result'],
				'reason'                => 'synthetic',
				'course_id'             => $course,
				'published_revision_id' => 1,
			);
		}
		/**
		 * Retain the gateway's required signature without provider work.
		 *
		 * @param int $course Exact course.
		 * @param int $principal Explicit principal.
		 * @return array
		 */
		public static function canonical_url( $course, $principal = 0 ): array {
			unset( $course, $principal );
			++$GLOBALS['media_policy_state']['provider_calls'];
			return array(); }
	}
}
$GLOBALS['media_policy_gateway_calls'] = array();
foreach ( array( 'allow', 'deny', 'unavailable' ) as $gateway_result ) {
	$GLOBALS['media_policy_gateway_result'] = $gateway_result;
	media_policy_assert( ( 'allow' === $gateway_result ) === media_policy_principal_allow( $owned, 18 ), 'Owned LMS explicit decisions remain gateway-authoritative.' );
	media_policy_assert( array( 52, 'content', 18 ) === end( $GLOBALS['media_policy_gateway_calls'] ), 'Explicit principal is forwarded through the existing LMS gateway argument.' );
}
$GLOBALS['media_policy_gateway_result'] = 'allow';
media_policy_assert( Free_Library_Policy_Service::decide_item_metadata_view( $owned, '', 18 )['allowed'] && array( 52, 'overview', 18 ) === end( $GLOBALS['media_policy_gateway_calls'] ), 'Owned course cover metadata retains its separate overview authority.' );
$owned->extra_data['lms_entity_type']   = 'attachment';
$GLOBALS['media_policy_gateway_result'] = 'allow';
media_policy_assert( Free_Library_Policy_Service::decide_item_content_download( $owned, '', 0 )['allowed'] && array( 52, 'content', 0 ) === end( $GLOBALS['media_policy_gateway_calls'] ), 'Owned attachment forwards genuine anonymous content authority.' );
$owned->extra_data['lms_sync_mode'] = '';
$before                             = count( $GLOBALS['media_policy_gateway_calls'] );
media_policy_assert( ! media_policy_principal_allow( $owned, 9 ) && count( $GLOBALS['media_policy_gateway_calls'] ) === $before, 'Ambiguous LMS denies before local roles without fallback authority.' );
media_policy_assert( 0 === $GLOBALS['media_policy_state']['provider_calls'] && 9 === get_current_user_id(), 'No provider effect or global-user mutation occurs.' );
fwrite( STDOUT, 'Media capability policy regression passed (' . $GLOBALS['media_policy_state']['assertions'] . " assertions).\n" );

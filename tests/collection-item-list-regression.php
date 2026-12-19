<?php

declare(strict_types=1);

/**
 * Shared-collection item-list regression.
 *
 * Synthetic private items without taxonomy must survive explicit collection
 * selection and enrichment. Explicit selections skip only the
 * catalogue-only type join; visibility, publication, and LMS authority
 * checks still apply, and request sharing authority flows into enrichment
 * with a per-item fallback for two-token requests.
 *
 * This file exercises the read service through mocks only. It proves SQL
 * source/behavior boundaries and list-enrichment credential plumbing; it
 * does not claim full end-to-end REST/database coverage.
 */

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

$collection_item_list_assertions = 0;

function collection_item_list_assert( bool $condition, string $message ): void {
	$GLOBALS['collection_item_list_assertions']++;
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Collection item-list regression failed: {$message}\n" );
	exit( 1 );
}

/** @return array<string,mixed> */
function collection_item_list_version( array $overrides = array() ): array {
	return array_merge(
		array(
			'id'                => 701,
			'item_id'           => 501,
			'source_type'       => 'local_file',
			'source_value'      => 'private://shared-list-main.pdf',
			'file_type'         => 'application/pdf',
			'file_size'         => 100,
			'is_encrypted'      => 0,
			'original_filename' => 'shared-list-main.pdf',
			'language_code'     => 'en',
			'variant_label'     => '',
			'version_role'      => 'main',
			'is_primary'        => 1,
			'timeline_group'    => 'original',
			'source_version_id' => null,
			'source_metadata'   => '',
			'readiness_status'  => 'ready',
			'playback_compatible' => 0,
			'provider_managed'  => 0,
			'source_hash'       => 'hash-list',
		),
		$overrides
	);
}

final class Collection_Item_List_DB {
	/**
	 * Native diagnostic privacy for required policy reads.
	 *
	 * @var bool
	 */
	private bool $policy_suppressed = false;

	/**
	 * Last rows from an acknowledged synthetic native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

	public $prefix = 'wp_';
	public $parents = array();
	public $children = array();
	public $child_types = array();
	public $references = array();
	public $siblings = array();
	public $versions = array();
	public $item = null;
	public $group_collection_ids = array();
	public $queries = array();
	public $last_error = '';
	public $catalogue_items = array();
	public $collection_tokens = array();
	public $collection_members = array();
	public $collection_grants = array();

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Native fixture result.
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $argument ) {
			$replacement = is_int( $argument ) || ctype_digit( (string) $argument )
				? (string) (int) $argument
				: "'" . addslashes( (string) $argument ) . "'";
			$query       = preg_replace_callback(
				'/%[ids]/',
				static function ( array $parts ) use ( $argument, $replacement ): string {
					return '%i' === $parts[0] ? '`' . str_replace( '`', '``', (string) $argument ) . '`' : $replacement;
				},
				(string) $query,
				1
			);
		}
		return (string) $query;
	}

	public function esc_like( $value ): string { return addcslashes( (string) $value, '_%\\' ); }

	public function get_row( $query, $format = null ) {
		unset( $format );
		$query = (string) $query;
		$this->queries[] = $query;
		$this->last_error = '';
		if ( false !== strpos( $query, 'SELECT * FROM wp_free_library_items WHERE id =' ) ) return $this->item;
		return null;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_col( $query ): array {
		$this->queries[]  = (string) $query;
		$query            = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$this->last_error = '';
		if ( false !== strpos( (string) $query, 'c.bp_group_id > 0' ) ) {
			return $this->group_collection_ids;
		}
		return array();
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_var( $query ) {
		$query        = (string) $query;
		$native_query = $query;
		$query        = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$query        = preg_replace( '/^SELECT 1 AS can_access FROM /', 'SELECT 1 FROM ', $query );
		if ( false !== strpos( $query, 'SHOW COLUMNS' ) ) {
			$this->queries[]  = $native_query;
			$this->last_error = '';
			if ( false !== strpos( $query, 'readiness_status' ) ) {
				return 'readiness_status';
			}
			if ( false !== strpos( $query, 'sort_order' ) ) {
				return 'sort_order';
			}
			return 0;
		}
		if ( false !== strpos( $query, 'FROM wp_free_library_collections WHERE id' ) ) {
			$this->queries[]  = $native_query;
			$this->last_error = '';
			preg_match( '/WHERE id = (\d+)/', $query, $matches );
			$collection_id = (int) ( $matches[1] ?? 0 );
			return $this->collection_tokens[ $collection_id ] ?? null;
		}
		if ( false !== strpos( $query, 'SELECT c.sharing_token FROM' ) ) {
			$this->queries[]  = $native_query;
			$this->last_error = '';
			preg_match( '/cr\.item_id = (\d+)/', $query, $matches );
			$item_id = (int) ( $matches[1] ?? 0 );
			preg_match( "/c\.sharing_token = '((?:[^'\\\\]|\\\\.)*)'/", $query, $token_matches );
			$presented = isset( $token_matches[1] ) ? stripcslashes( $token_matches[1] ) : '';
			foreach ( $this->collection_tokens as $collection_id => $stored ) {
				if ( '' !== $presented && hash_equals( (string) $stored, (string) $presented ) && ! empty( $this->collection_members[ $collection_id . ':' . $item_id ] ) ) {
					return $stored;
				}
			}
			return null;
		}
		if ( false !== strpos( $query, 'SELECT COUNT(DISTINCT i.id)' ) ) {
			$this->queries[]  = $native_query;
			$this->last_error = '';
			return count( $this->catalogue_items );
		}
		if ( false !== strpos( $query, "sa.entity_type = 'collection'" ) && false !== strpos( $query, 'SELECT 1 FROM' ) ) {
			$this->queries[]  = $native_query;
			$this->last_error = '';
			preg_match( '/sa\.user_id = (\d+)/', $query, $user_matches );
			preg_match( '/cr\.item_id = (\d+)/', $query, $item_matches );
			$user_id = (int) ( $user_matches[1] ?? 0 );
			$item_id = (int) ( $item_matches[1] ?? 0 );
			return ! empty( $this->collection_grants[ $item_id . ':' . $user_id ] ) ? 1 : null;
		}
		$this->queries[]  = $native_query;
		$this->last_error = '';
		return 0;
	}

	public function get_results( $query, $format = null ): array {
		$query = (string) $query;
		if ( false !== strpos( $query, 'SELECT DISTINCT i.*' ) && false !== strpos( $query, 'FROM wp_free_library_items i' ) ) {
			$this->queries[] = $query;
			$this->last_error = '';
			return $this->catalogue_items;
		}
		if ( false !== strpos( $query, 'SELECT DISTINCT i.id, i.lms_mode' ) ) {
			$this->queries[] = $query;
			$this->last_error = '';
			$rows = array();
			foreach ( $this->catalogue_items as $catalogue_item ) {
				$rows[] = (object) array(
					'id'         => (int) $catalogue_item->id,
					'lms_mode'   => (int) ( $catalogue_item->lms_mode ?? 0 ),
					'extra_data' => $catalogue_item->extra_data ?? '',
				);
			}
			return $rows;
		}
		unset( $format );
		$query = (string) $query;
		$this->queries[] = $query;
		$this->last_error = '';
		if ( false !== strpos( $query, 'translation_group_id' ) ) return $this->siblings;
		if ( false !== strpos( $query, 'free_library_item_relations' ) ) return $this->references;
		if ( false !== strpos( $query, 'WHERE parent_id = 1' ) ) return $this->children;
		if ( false !== strpos( $query, 'WHERE parent_id IN' ) ) return $this->children;
		if ( false !== strpos( $query, 'WHERE id IN' ) ) return $this->parents;
		if ( false !== strpos( $query, 'item_versions' ) ) return $this->versions;
		if ( false !== strpos( $query, 'item_author_relationships' ) || false !== strpos( $query, 'term_relationships' ) ) {
			if ( false !== strpos( $query, 'taxonomy = \'type\'' ) ) return $this->child_types;
			return array();
		}
		return array();
	}

	/**
	 * Preserve the native error-suppression protocol for policy SELECTs.
	 *
	 * @param bool $value New suppression mode.
	 * @return bool Previous mode.
	 */
	public function suppress_errors( bool $value ): bool {
		$previous                = $this->policy_suppressed;
		$this->policy_suppressed = $value;
		return $previous;
	}

	/**
	 * Acknowledge only exact native SELECT projections used by item policy.
	 *
	 * @param string $query Prepared SQL.
	 * @return int|false Native row count or query refusal.
	 */
	public function query( string $query ): int|false {
		if ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) ) {
			$hit = $this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = empty( $hit ) ? array() : array( (object) array( 'can_access' => '1' ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$ids = $this->get_col( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $ids );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			$this->queries[] = $query;
			preg_match( '/cr\.item_id = ([0-9]+)/', $query, $item );
			preg_match( '/AND c\.id = ([0-9]+)/', $query, $selected );
			preg_match( "/c\\.sharing_token = '((?:[^'\\\\]|\\\\.)*)'/", $query, $presented );
			$this->last_result = array();
			foreach ( $this->collection_tokens as $id => $stored ) {
				if ( empty( $this->collection_members[ $id . ':' . (int) ( $item[1] ?? 0 ) ] ) || ! is_string( $stored ) || '' === $stored ) {
					continue; }
				if ( isset( $selected[1] ) ? (int) $id !== (int) $selected[1] : ( ! isset( $presented[1] ) || 0 !== strcasecmp( $stored, stripcslashes( $presented[1] ) ) ) ) {
					continue; }
				$this->last_result[] = (object) array(
					'id'            => (string) $id,
					'sharing_token' => $stored,
				);
				break;
			}
			return count( $this->last_result );
		}
		$this->last_error = 'Unexpected synthetic policy SELECT.';
		return false;
	}
}

function collection_item_list_catalogue_queries( array $queries ): array {
	return array_values( array_filter(
		$queries,
		static function ( $query ) {
			return false !== strpos( $query, 'FROM wp_free_library_items i' );
		}
	) );
}

// Source contract: explicit selection skips only the catalogue-only type
// join; visibility, publication, and LMS authority stay in place.
$discovery_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-discovery-scope.php' );
collection_item_list_assert( false !== strpos( $discovery_source, 'explicit_item_selection' ), 'discovery scope tracks explicit item selection' );
collection_item_list_assert( false !== strpos( $discovery_source, "! empty( \$params['include'] )" ), 'discovery scope derives explicit selection from include' );
collection_item_list_assert( false !== strpos( $discovery_source, '! $state->explicit_item_selection' ), 'type visibility skips only explicit selections' );
collection_item_list_assert( false !== strpos( $discovery_source, "t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1" ), 'type visibility retains the catalogue-only predicate' );

$read_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php' );
$get_items_source = item_read_policy_method_source( $read_source, 'catalogue_items' );
collection_item_list_assert( false !== strpos( item_read_policy_method_source( $read_source, 'get_items' ), 'catalogue_items( $params, false )' ), 'ordinary list reads delegate to the shared discovery implementation' );
collection_item_list_assert( false !== strpos( $get_items_source, '$item_share_tokens' ), 'list reads build a per-item token fallback map' );
collection_item_list_assert( false !== strpos( $get_items_source, 'decide_item_content_read( $candidate, $item_token )' ), 'fallback checks the direct token first' );
collection_item_list_assert( false !== strpos( $get_items_source, 'decide_item_metadata_view( $candidate, $collection_token )' ), 'fallback checks collection view where direct content fails' );
$enrich_source = item_read_policy_method_source( $read_source, 'enrich_items' );
collection_item_list_assert( false !== strpos( $enrich_source, 'decide_item_content_read( $item, $item_share_token )' ), 'final format/content loop uses the fallback token' );
collection_item_list_assert( false !== strpos( $enrich_source, 'decide_item_metadata_view( (object) $p, $share_token )' ), 'holder projection keeps the request token, not the fallback map' );

$service = new Free_Library_Item_Read_Service();

// SQL behavior: explicit include avoids the catalogue-only join while normal
// discovery retains it; both keep publication and visibility predicates.
item_read_policy_reset();
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array();
$service->get_items( array( 'include' => array( 501, 502 ) ) );
$explicit_catalogue = collection_item_list_catalogue_queries( $list_db->queries );
collection_item_list_assert( 1 <= count( $explicit_catalogue ), 'explicit include executes a catalogue read' );
foreach ( $explicit_catalogue as $explicit_query ) {
	collection_item_list_assert( false === strpos( $explicit_query, 't_catalogue_type' ), 'explicit include avoids the catalogue-only type join' );
	collection_item_list_assert( false !== strpos( $explicit_query, "i.status = 'publish'" ), 'explicit include retains publication' );
	collection_item_list_assert( false !== strpos( $explicit_query, "i.visibility = 'public'" ), 'explicit include retains visibility' );
}

item_read_policy_reset();
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array();
$service->get_items( array() );
$normal_catalogue = collection_item_list_catalogue_queries( $list_db->queries );
collection_item_list_assert( 1 <= count( $normal_catalogue ), 'normal discovery executes a catalogue read' );
$normal_has_type = false;
foreach ( $normal_catalogue as $normal_query ) {
	if ( false !== strpos( $normal_query, "t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1" ) ) {
		$normal_has_type = true;
	}
}
collection_item_list_assert( $normal_has_type, 'normal discovery retains the catalogue-only type predicate' );

// Group libraries: items saved to a group are stored unlisted, so the general
// catalogue leaves them out. A list narrowed to the collection of one of the
// viewer's own groups (the group's Library page), or to such a group (in-group
// search), must list them; no other request may.
if ( ! function_exists( 'groups_get_user_groups' ) ) {
	/** @return array{groups:array<int,int>,total:int} */
	function groups_get_user_groups( int $user_id ): array {
		$groups = $user_id > 0 ? array_keys( array_filter( (array) $GLOBALS['item_read_policy_state']['group_membership'] ) ) : array();
		return array( 'groups' => $groups, 'total' => count( $groups ) );
	}
}

/**
 * @param array<string,mixed> $params Request parameters.
 * @param array<int,bool>     $groups Group memberships of the viewer.
 * @return array<int,string> Catalogue queries, whitespace collapsed.
 */
function collection_item_list_group_queries( Free_Library_Item_Read_Service $service, array $params, int $user_id, array $groups ): array {
	item_read_policy_reset();
	$GLOBALS['item_read_policy_state']['user_id']          = $user_id;
	$GLOBALS['item_read_policy_state']['member_access']    = $user_id > 0;
	$GLOBALS['item_read_policy_state']['group_membership'] = $groups;
	$db                  = new Collection_Item_List_DB();
	$GLOBALS['wpdb']     = $db;
	$db->catalogue_items = array();
	$service->get_items( $params );
	$queries = collection_item_list_catalogue_queries( $db->queries );
	collection_item_list_assert( 1 <= count( $queries ), 'group library request executes a catalogue read' );
	return array_map( static fn( string $query ): string => (string) preg_replace( '/\s+/', ' ', $query ), $queries );
}

$group_scope = '/\(i\.is_unlisted = 0 OR EXISTS \(SELECT 1 FROM \S+ cr_group_list JOIN \S+ c_group_list ON c_group_list\.id = cr_group_list\.collection_id WHERE cr_group_list\.item_id = i\.id AND /';
foreach ( collection_item_list_group_queries( $service, array( 'collections' => array( 9 ) ), 42, array( 11 => true ) ) as $group_query ) {
	collection_item_list_assert( 1 === preg_match( $group_scope, $group_query ), 'a member listing a collection may see its group-library items' );
	collection_item_list_assert( false !== strpos( $group_query, 'cr_group_list.collection_id IN (9) AND c_group_list.bp_group_id IN (11)' ), 'the exception is bound to the requested collection and the viewer\'s own groups' );
	collection_item_list_assert( false !== strpos( $group_query, "i.status = 'publish'" ) && false !== strpos( $group_query, "i.visibility = 'public'" ), 'the group library list keeps publication and visibility' );
}
// The host's group Library page sends the collection as one scalar query value with paging.
foreach ( collection_item_list_group_queries( $service, array( 'collections' => '9', 'per_page' => 12, 'page' => 1 ), 42, array( 11 => true, 14 => true ) ) as $group_query ) {
	collection_item_list_assert( false !== strpos( $group_query, 'cr_group_list.collection_id IN (9) AND c_group_list.bp_group_id IN (11,14)' ), 'the Network group Library request lists the group\'s unlisted items' );
}
foreach ( collection_item_list_group_queries( $service, array( 'bp_group_id' => 11 ), 42, array( 11 => true ) ) as $group_query ) {
	collection_item_list_assert( false !== strpos( $group_query, 'c_group_list.bp_group_id = 11 AND c_group_list.bp_group_id IN (11)' ), 'in-group search lists the group\'s own unlisted items' );
}
$closed_cases = array(
	'the general catalogue'                 => array( array(), 42, array( 11 => true ) ),
	'another group\'s search'                => array( array( 'bp_group_id' => 12 ), 42, array( 11 => true ) ),
	'a member of no group'                  => array( array( 'collections' => array( 9 ) ), 42, array() ),
	'a signed-out visitor'                  => array( array( 'collections' => array( 9 ) ), 0, array() ),
);
foreach ( $closed_cases as $closed_label => $closed_case ) {
	foreach ( collection_item_list_group_queries( $service, $closed_case[0], $closed_case[1], $closed_case[2] ) as $group_query ) {
		collection_item_list_assert( false === strpos( $group_query, 'cr_group_list' ), $closed_label . ' gets no unlisted exception' );
		collection_item_list_assert( false !== strpos( $group_query, 'i.is_unlisted = 0' ), $closed_label . ' still excludes unlisted items' );
	}
}

// Shared-collection fixtures: two private same-holder items with ready
// PDF/EPUB versions and minimal taxonomy rows.
function collection_item_list_private_item( int $id, array $overrides = array() ): object {
	return item_read_policy_item( array_merge(
		array(
			'id'             => $id,
			'slug'           => 'shared-item-' . $id,
			'title'          => 'Shared item ' . $id,
			'visibility'     => 'private',
			'author_id'      => 77,
			'status'         => 'publish',
			'parent_id'      => 0,
			'sharing_token'  => '',
			'thumbnail_path' => 'covers/' . $id . '.jpg',
			'og_image_path'  => 'covers/' . $id . '-og.jpg',
		),
		$overrides
	) );
}

$item_501 = collection_item_list_private_item( 501 );
$item_502 = collection_item_list_private_item( 502 );
$collection_token = 'synthetic-collection-secret';

// Token list enriches private PDF/EPUB rows with file, download, and cover
// URLs while never returning the raw bearer.
item_read_policy_reset();
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array( $item_501, $item_502 );
$list_db->collection_tokens = array( 311 => $collection_token );
$list_db->collection_members = array( '311:501' => true, '311:502' => true );
$list_db->versions = array(
	collection_item_list_version( array( 'id' => 711, 'item_id' => 501 ) ),
	collection_item_list_version( array( 'id' => 712, 'item_id' => 501, 'source_type' => 'local_file', 'source_value' => 'private://shared-501.epub', 'file_type' => 'application/epub+zip', 'original_filename' => 'shared-501.epub', 'is_primary' => 0 ) ),
	collection_item_list_version( array( 'id' => 713, 'item_id' => 502, 'source_value' => 'private://shared-502.pdf', 'original_filename' => 'shared-502.pdf' ) ),
);
$list_db->child_types = array();
$token_list = $service->get_items( array( 'include' => array( 501, 502 ), 'collection_id' => 311, 'collection_share_token' => $collection_token, 'per_page' => 100 ) );
collection_item_list_assert( 2 === count( $token_list['data'] ), 'collection token list returns both shared rows' );
collection_item_list_assert( 2 === (int) $token_list['total'], 'collection token list total matches the shared rows' );
foreach ( $token_list['data'] as $token_row ) {
	collection_item_list_assert( ! empty( $token_row['versions'] ), 'collection token preserves ready versions' );
	collection_item_list_assert( false !== strpos( (string) ( $token_row['versions'][0]['url'] ?? '' ), '/downloads/version/' ), 'collection token file URL uses the delivery route' );
	collection_item_list_assert( false !== strpos( (string) ( $token_row['versions'][0]['url'] ?? '' ), 'media_cap=unexpected-media-capability' ), 'collection token file URL carries a scoped capability' );
	collection_item_list_assert( ! empty( $token_row['source_url'] ) && ! empty( $token_row['download_url'] ), 'collection token exposes file/reader download locators' );
	collection_item_list_assert( false !== strpos( (string) ( $token_row['cover_url'] ?? '' ), 'cover.jpg' ), 'collection token exposes the cover URL' );
	collection_item_list_assert( true === ( $token_row['content_summary']['readable'] ?? false ) && true === ( $token_row['content_summary']['downloadable'] ?? false ), 'collection token exposes path-free readable/downloadable hints' );
	collection_item_list_assert( ! array_key_exists( 'sharing_token', $token_row ), 'collection token response scrubs the stored bearer' );
}
collection_item_list_assert( false === strpos( wp_json_encode( $token_list ), $collection_token ), 'ordinary token-list fields never leak the raw collection bearer' );
collection_item_list_assert( false === strpos( wp_json_encode( $token_list['_lms_authority'] ?? array() ), $collection_token ), 'authority metadata never caches the raw bearer' );

// No token and no grant withholds versions and derived locators.
item_read_policy_reset();
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array( $item_501, $item_502 );
$list_db->collection_tokens = array( 311 => $collection_token );
$list_db->collection_members = array( '311:501' => true, '311:502' => true );
$list_db->versions = array(
	collection_item_list_version( array( 'id' => 711, 'item_id' => 501 ) ),
	collection_item_list_version( array( 'id' => 713, 'item_id' => 502, 'source_value' => 'private://shared-502.pdf', 'original_filename' => 'shared-502.pdf' ) ),
);
$list_db->child_types = array();
$denied_list = $service->get_items( array( 'include' => array( 501, 502 ), 'collection_id' => 311, 'per_page' => 100 ) );
collection_item_list_assert( 2 === count( $denied_list['data'] ), 'mock rows remain visible for the enrichment-denial check' );
foreach ( $denied_list['data'] as $denied_row ) {
	collection_item_list_assert( array() === $denied_row['versions'], 'missing credential withholds versions' );
	collection_item_list_assert( null === $denied_row['source_url'] && null === $denied_row['download_url'], 'missing credential clears derived locators' );
}
collection_item_list_assert( false === strpos( wp_json_encode( $denied_list ), 'media_cap=unexpected-media-capability' ), 'uncredentialed list mints no media capability' );

// A named collection grant works without presenting the bearer.
item_read_policy_reset();
$GLOBALS['item_read_policy_state']['user_id'] = 101;
$GLOBALS['item_read_policy_state']['member_access'] = true;
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array( $item_501 );
$list_db->collection_tokens = array( 311 => $collection_token );
$list_db->collection_members = array( '311:501' => true );
$list_db->collection_grants = array( '501:101' => true );
$list_db->versions = array( collection_item_list_version( array( 'id' => 711, 'item_id' => 501 ) ) );
$list_db->child_types = array();
$grant_list = $service->get_items( array( 'include' => array( 501 ), 'collection_id' => 311, 'per_page' => 100 ) );
collection_item_list_assert( 1 === count( $grant_list['data'] ) && 1 === count( $grant_list['data'][0]['versions'] ), 'named recipient grant enriches without the bearer' );
collection_item_list_assert( false !== strpos( (string) ( $grant_list['data'][0]['versions'][0]['url'] ?? '' ), 'media_cap=unexpected-media-capability' ), 'named grant issues a scoped capability' );

// A foreign or unrelated token grants nothing.
item_read_policy_reset();
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array( $item_501 );
$list_db->collection_tokens = array( 311 => $collection_token );
$list_db->collection_members = array( '311:501' => true );
$list_db->versions = array( collection_item_list_version( array( 'id' => 711, 'item_id' => 501 ) ) );
$list_db->child_types = array();
$foreign_list = $service->get_items( array( 'include' => array( 501 ), 'collection_id' => 311, 'collection_share_token' => 'foreign-token', 'per_page' => 100 ) );
collection_item_list_assert( array() === $foreign_list['data'][0]['versions'], 'foreign collection bearer withholds versions' );
collection_item_list_assert( false === strpos( wp_json_encode( $foreign_list ), 'foreign-token' ), 'foreign bearer never echoes in ordinary fields' );
collection_item_list_assert( false === strpos( wp_json_encode( $foreign_list ), $collection_token ), 'stored bearer never echoes for a foreign attempt' );

// A direct item bearer is preserved and still enriches its own row.
item_read_policy_reset();
$direct_item = collection_item_list_private_item( 503, array( 'slug' => 'direct-item-503', 'title' => 'Direct item 503', 'sharing_token' => 'item-secret-503' ) );
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array( $direct_item );
$list_db->versions = array( collection_item_list_version( array( 'id' => 721, 'item_id' => 503, 'source_value' => 'private://direct-503.pdf', 'original_filename' => 'direct-503.pdf' ) ) );
$list_db->child_types = array();
$direct_list = $service->get_items( array( 'include' => array( 503 ), 'share_token' => 'item-secret-503', 'per_page' => 100 ) );
collection_item_list_assert( 1 === count( $direct_list['data'][0]['versions'] ), 'direct item bearer preserves versions' );
collection_item_list_assert( false !== strpos( (string) ( $direct_list['data'][0]['versions'][0]['url'] ?? '' ), 'media_cap=unexpected-media-capability' ), 'direct bearer issues a scoped capability' );
collection_item_list_assert( false === strpos( wp_json_encode( $direct_list ), 'item-secret-503' ), 'direct bearer never echoes in ordinary fields' );

// Two-token union: a wrong direct bearer plus a valid collection bearer
// enriches through the collection fallback; the wrong bearer alone does not.
item_read_policy_reset();
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array( $item_501 );
$list_db->collection_tokens = array( 311 => $collection_token );
$list_db->collection_members = array( '311:501' => true );
$list_db->versions = array( collection_item_list_version( array( 'id' => 711, 'item_id' => 501 ) ) );
$list_db->child_types = array();
$union_list = $service->get_items( array( 'include' => array( 501 ), 'collection_id' => 311, 'share_token' => 'wrong-direct', 'collection_share_token' => $collection_token, 'per_page' => 100 ) );
collection_item_list_assert( 1 === count( $union_list['data'][0]['versions'] ), 'two-token union falls back to the collection bearer' );
collection_item_list_assert( false !== strpos( (string) ( $union_list['data'][0]['versions'][0]['url'] ?? '' ), 'media_cap=unexpected-media-capability' ), 'union fallback issues a scoped capability' );
collection_item_list_assert( false === strpos( wp_json_encode( $union_list ), $collection_token ) && false === strpos( wp_json_encode( $union_list ), 'wrong-direct' ), 'union response never echoes either bearer' );

item_read_policy_reset();
$list_db = new Collection_Item_List_DB();
$GLOBALS['wpdb'] = $list_db;
$list_db->catalogue_items = array( $item_501 );
$list_db->collection_tokens = array( 311 => $collection_token );
$list_db->collection_members = array( '311:501' => true );
$list_db->versions = array( collection_item_list_version( array( 'id' => 711, 'item_id' => 501 ) ) );
$list_db->child_types = array();
$wrong_only_list = $service->get_items( array( 'include' => array( 501 ), 'share_token' => 'wrong-direct', 'per_page' => 100 ) );
collection_item_list_assert( array() === $wrong_only_list['data'][0]['versions'], 'wrong direct bearer alone withholds versions' );

echo "Collection item-list regression passed with " . (int) $GLOBALS['collection_item_list_assertions'] . " assertions.\n";

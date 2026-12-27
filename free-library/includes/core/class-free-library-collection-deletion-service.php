<?php
/**
 * Checked deletion of one childless collection and its exact dependents.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns only canonical collection deletion and its checked transaction completion.
 *
 * @phpstan-type DeletionContext array{db:wpdb,table:string,relations:string,grants:string,connection:int,token:string}
 */
final class Free_Library_Collection_Deletion_Service {
	/** Keep construction within the finite public operation. */
	private function __construct() {}

	/**
	 * Delete only a childless target and acknowledge its owned commit.
	 *
	 * @param int $collection_id Exact positive target.
	 * @param int $actor_id Explicit current principal.
	 * @return array{id:int}|WP_Error
	 */
	public static function delete( int $collection_id, int $actor_id ): array|WP_Error {
		$result = ( new self() )->delete_record( $collection_id, $actor_id );
		if ( is_array( $result ) && class_exists( 'Free_Library_Share_Links', false ) ) {
			Free_Library_Share_Links::delete_of_objects( 'collection', array( $collection_id ) );
		}
		return $result;
	}

	/**
	 * Prove captured object continuity without using a replacement global handle.
	 *
	 * @param wpdb $owner Captured database object.
	 * @return bool
	 * @phpstan-impure
	 */
	private function same_object( wpdb $owner ): bool {
		return ( $GLOBALS['wpdb'] ?? null ) === $owner;
	}

	/**
	 * Reuse the established passive state probe on the captured object.
	 *
	 * @param wpdb $owner Captured database object.
	 * @return bool|null Active, idle, or unknown.
	 * @phpstan-impure
	 */
	private function state( wpdb $owner ): ?bool {
		if ( ! $this->same_object( $owner ) ) {
			return null;
		}
		try {
			$active = Free_Library_Transaction_State::is_active( $owner );
			return $this->same_object( $owner ) ? $active : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Prove exact object, native connection and private session token continuity.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @return bool
	 * @phpstan-impure
	 */
	private function session( array $context ): bool {
		return $this->same_object( $context['db'] ) && $this->integer( $this->db( $context['db'], 'get_var', array( 'SELECT CONNECTION_ID()' ) ) ) === $context['connection'] && $this->db( $context['db'], 'get_var', array( 'SELECT @free_library_collection_deletion_owner' ) ) === $context['token'];
	}

	/**
	 * Roll back only a positively identified active owned transaction.
	 *
	 * @param array    $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param WP_Error $error Original finite failure.
	 * @return WP_Error
	 */
	private function abort( array $context, WP_Error $error ): WP_Error {
		if ( ! $this->session( $context ) || true !== $this->state( $context['db'] ) || ! $this->session( $context ) ) {
			return $this->failure( 'unverified' );
		}
		$result = $this->db( $context['db'], 'query', array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
		if ( ! in_array( $result, array( 0, 1 ), true ) || false !== $this->state( $context['db'] ) || ! $this->session( $context ) ) {
			return $this->failure( 'unverified' );
		}
		$data                        = $error->get_error_data();
		$data                        = is_array( $data ) ? $data : array( 'status' => 500 );
		$data['transaction_outcome'] = 'rolled_back';
		$error->add_data( $data );
		return $error;
	}

	/**
	 * Admit native canonical stored integer values without narrowing overflow.
	 *
	 * @param mixed $value Stored integer.
	 * @param bool  $positive Require positive instead of nonnegative.
	 * @return int|false
	 */
	private function integer( mixed $value, bool $positive = true ): int|false {
		if ( is_int( $value ) ) {
			return $value >= ( $positive ? 1 : 0 ) ? $value : false;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
			return false;
		}
		$max = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $max ) || ( strlen( $value ) === strlen( $max ) && strcmp( $value, $max ) > 0 ) || ( $positive && '0' === $value ) ) {
			return false;
		}
		return (int) $value;
	}

	/**
	 * Validate the native suppression result before using it for restoration.
	 *
	 * @param mixed $value Native response.
	 * @return bool
	 */
	private function valid_suppression( mixed $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Validate native associative row values without inventing schema defaults.
	 *
	 * @param mixed $row Candidate row.
	 * @return bool
	 * @phpstan-assert-if-true array<string,scalar|null> $row
	 */
	private function native_row( mixed $row ): bool {
		if ( ! is_array( $row ) ) {
			return false;
		}
		foreach ( $row as $key => $value ) {
			if ( ! is_string( $key ) || ( null !== $value && ! is_scalar( $value ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Contain one finite native database call and its diagnostic boundary.
	 *
	 * @param wpdb         $owner Captured database.
	 * @param string       $method Finite method.
	 * @param array<mixed> $arguments Arguments.
	 * @return mixed
	 */
	private function db( wpdb $owner, string $method, array $arguments ): mixed {
		$previous = null;
		try {
			if ( ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->valid_suppression( $previous ) || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$owner->last_error = '';
			$result            = $owner->$method( ...$arguments );
			return $this->clean( $owner ) ? $result : $this->failure();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$owner->last_error = '';
			if ( is_bool( $previous ) && ! $this->restore( $owner, $previous ) ) {
				return $this->failure();
			}
		}
	}

	/**
	 * Restore native diagnostic suppression with a checked return and clean handle.
	 *
	 * @param wpdb $owner Captured database.
	 * @param bool $previous Original suppression.
	 * @return bool
	 */
	private function restore( wpdb $owner, bool $previous ): bool {
		try {
			$owner->last_error = '';
			$result            = $owner->suppress_errors( $previous );
			return $this->valid_suppression( $result ) && $this->clean( $owner );
		} catch ( Throwable $error ) {
			return false;
		} finally {
			$owner->last_error = '';
		}
	}

	/**
	 * Check diagnostics without following a replacement global handle.
	 *
	 * @param wpdb $owner Captured database.
	 * @return bool
	 * @phpstan-impure
	 */
	private function clean( wpdb $owner ): bool {
		return '' === $owner->last_error && $this->same_object( $owner );
	}

	/**
	 * Require current principal identity on this captured object.
	 *
	 * @param wpdb $owner Captured database.
	 * @param int  $actor_id Explicit actor.
	 * @return true|WP_Error
	 */
	private function principal( wpdb $owner, int $actor_id ): true|WP_Error {
		$previous = null;
		try {
			if ( ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->valid_suppression( $previous ) ) {
				return $this->failure();
			}
			$owner->last_error = '';
			return $actor_id > 0 && get_current_user_id() === $actor_id ? true : $this->forbidden();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean = $this->clean( $owner );
			if ( is_bool( $previous ) && ! $this->restore( $owner, $previous ) ) {
				return $this->failure();
			}
			if ( ! $clean ) {
				return $this->failure();
			}
		}
	}

	/**
	 * Evaluate only the established management helper on the original locked row.
	 *
	 * @param wpdb                      $owner Captured database.
	 * @param array<string,scalar|null> $row Raw locked preimage.
	 * @param int                       $actor_id Explicit current principal.
	 * @return true|WP_Error
	 */
	private function authorize( wpdb $owner, array $row, int $actor_id ): true|WP_Error {
		$previous = null;
		try {
			if ( ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->valid_suppression( $previous ) ) {
				return $this->failure();
			}
			$owner->last_error = '';
			if ( $actor_id <= 0 || get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			$allowed = free_library_user_can_manage_collection( (object) $row, $actor_id );
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			return true === $allowed ? true : $this->forbidden();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean = $this->clean( $owner );
			if ( is_bool( $previous ) && ! $this->restore( $owner, $previous ) ) {
				return $this->failure();
			}
			if ( ! $clean ) {
				return $this->failure();
			}
		}
	}

	/**
	 * Reprove the active native fence and current principal at a write boundary.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int   $actor_id Explicit principal.
	 * @return true|WP_Error
	 */
	private function active( array $context, int $actor_id ): true|WP_Error {
		$principal = $this->principal( $context['db'], $actor_id );
		if ( is_wp_error( $principal ) ) {
			return $principal;
		}
		if ( true !== $this->state( $context['db'] ) || ! $this->session( $context ) ) {
			return $this->failure( 'unverified' );
		}
		return $this->principal( $context['db'], $actor_id );
	}

	/**
	 * Reprove original-row management authority immediately before each actual write.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param array<string,scalar|null> $original Locked collection preimage.
	 * @param int                       $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function write_authority( array $context, array $original, int $actor_id ): true|WP_Error {
		$allowed = $this->authorize( $context['db'], $original, $actor_id );
		return is_wp_error( $allowed ) ? $allowed : $this->active( $context, $actor_id );
	}

	/**
	 * Return only the neutral deletion failure and optional completion evidence.
	 *
	 * @param string|null $outcome Available completion evidence.
	 * @return WP_Error
	 */
	private function failure( ?string $outcome = null ): WP_Error {
		$data = array( 'status' => 500 );
		if ( null !== $outcome ) {
			$data['transaction_outcome'] = $outcome;
		}
		return new WP_Error( 'db_error', __( 'The collection could not be deleted.', 'free-library' ), $data );
	}

	/**
	 * Return the finite incompatible-storage result.
	 *
	 * @return WP_Error
	 */
	private function storage(): WP_Error {
		return new WP_Error( 'collection_storage_unavailable', __( 'The collection storage is not ready.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Return the established management authority denial.
	 *
	 * @return WP_Error
	 */
	private function forbidden(): WP_Error {
		return new WP_Error( 'forbidden', __( 'You do not have permission to manage this collection.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Admit, lock, delete and complete one finite invocation.
	 *
	 * @param int $collection_id Target identity.
	 * @param int $actor_id Current principal.
	 * @return array{id:int}|WP_Error
	 */
	private function delete_record( int $collection_id, int $actor_id ): array|WP_Error {
		if ( $collection_id <= 0 ) {
			return $this->failure();
		}
		$owner = $GLOBALS['wpdb'] ?? null;
		if ( ! $owner instanceof wpdb ) {
			return $this->failure();
		}
		try {
			$principal = $this->principal( $owner, $actor_id );
			if ( is_wp_error( $principal ) ) {
				return $principal;
			}
			$tables = $this->tables( $owner, $actor_id );
			if ( is_wp_error( $tables ) ) {
				return $tables;
			}
			$context = $this->admit( $owner, $tables );
		} catch ( Throwable $error ) {
			return $this->failure();
		}
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		try {
			$started = $this->db( $owner, 'query', array( 'START TRANSACTION' ) );
			if ( ! in_array( $started, array( 0, 1 ), true ) || true !== $this->state( $owner ) || ! $this->session( $context ) ) {
				return $this->abort( $context, $this->failure( 'unverified' ) );
			}
			$result = $this->delete_locked( $context, $collection_id, $actor_id );
			if ( is_wp_error( $result ) ) {
				return $this->abort( $context, $result );
			}
			$owned = $this->active( $context, $actor_id );
			if ( is_wp_error( $owned ) ) {
				return $this->abort( $context, $owned );
			}
			$committed = $this->db( $owner, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			if ( ! in_array( $committed, array( 0, 1 ), true ) || false !== $this->state( $owner ) || ! $this->session( $context ) ) {
				return $this->abort( $context, $this->failure( 'unverified' ) );
			}
			return true === $this->principal( $owner, $actor_id ) ? array( 'id' => $collection_id ) : $this->failure( 'unverified' );
		} catch ( Throwable $error ) {
			return $this->abort( $context, $this->failure() );
		}
	}

	/**
	 * Resolve only passive fixed maps with fresh diagnostic and principal checks.
	 *
	 * @param wpdb $owner Captured database.
	 * @param int  $actor_id Explicit current actor.
	 * @return array{table:string,relations:string,grants:string}|WP_Error
	 */
	private function tables( wpdb $owner, int $actor_id ): array|WP_Error {
		$previous = null;
		try {
			if ( ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->valid_suppression( $previous ) ) {
				return $this->failure();
			}
			$owner->last_error = '';
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			$table = Free_Library_Database::instance()->get_table_name( 'collections' );
			if ( ! $this->clean( $owner ) || ! is_string( $table ) || '' === $table ) {
				return $this->failure();
			}
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			$relations = Free_Library_Database::instance()->get_table_name( 'collection_relationships' );
			if ( ! $this->clean( $owner ) || ! is_string( $relations ) || '' === $relations ) {
				return $this->failure();
			}
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			$grants = Free_Library_Database::instance()->get_table_name( 'shared_access' );
			if ( ! $this->clean( $owner ) || ! is_string( $grants ) || '' === $grants ) {
				return $this->failure();
			}
			return get_current_user_id() === $actor_id ? array(
				'table'     => $table,
				'relations' => $relations,
				'grants'    => $grants,
			) : $this->forbidden();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean = $this->clean( $owner );
			if ( is_bool( $previous ) && ! $this->restore( $owner, $previous ) ) {
				return $this->failure();
			}
			if ( ! $clean ) {
				return $this->failure();
			}
		}
	}

	/**
	 * Admit checked transactional storage and a fresh native connection fence.
	 *
	 * @param wpdb                                               $owner Captured database.
	 * @param array{table:string,relations:string,grants:string} $tables Exact fixed maps.
	 * @return DeletionContext|WP_Error
	 */
	private function admit( wpdb $owner, array $tables ): array|WP_Error {
		$autocommit = $this->db( $owner, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== $this->state( $owner ) ) {
			return $this->failure();
		}
		foreach ( $tables as $table ) {
			$sql = $this->db( $owner, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
			if ( ! is_string( $sql ) || '' === $sql ) {
				return $this->failure();
			}
			$engine = $this->db( $owner, 'get_var', array( $sql ) );
			if ( null === $engine || ( is_string( $engine ) && 'innodb' !== strtolower( $engine ) ) ) {
				return $this->storage();
			}
			if ( ! is_string( $engine ) ) {
				return $this->failure();
			}
		}
		foreach ( array(
			array( $tables['table'], 'PRIMARY', array( 'id' ), 0 ),
			array( $tables['table'], 'parent_id', array( 'parent_id' ), 1 ),
			array( $tables['relations'], 'PRIMARY', array( 'collection_id', 'item_id' ), 0 ),
			array( $tables['grants'], 'PRIMARY', array( 'id' ), 0 ),
			array( $tables['grants'], 'entity', array( 'entity_type', 'entity_id' ), 1 ),
		) as list( $table, $name, $columns, $non_unique ) ) {
			$index = $this->index( $owner, $table, $name, $columns, $non_unique );
			if ( is_wp_error( $index ) ) {
				return $index;
			}
		}
		$connection = $this->integer( $this->db( $owner, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
		if ( false === $connection ) {
			return $this->failure();
		}
		try {
			$token = bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $error ) {
			return $this->failure();
		}
		$sql = $this->db( $owner, 'prepare', array( 'SET @free_library_collection_deletion_owner = %s', $token ) );
		if ( ! is_string( $sql ) || '' === $sql || ! in_array( $this->db( $owner, 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return $this->failure();
		}
		$context    = array_merge(
			$tables,
			array(
				'db'         => $owner,
				'connection' => $connection,
				'token'      => $token,
			)
		);
		$autocommit = $this->db( $owner, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		return in_array( $autocommit, array( 1, '1' ), true ) && false === $this->state( $owner ) && $this->session( $context ) ? $context : $this->failure();
	}

	/**
	 * Require one exact native BTREE key without treating malformed metadata as absence.
	 *
	 * @param wpdb   $owner Captured database.
	 * @param string $table Fixed table.
	 * @param string $name Required key.
	 * @param array  $columns Ordered required columns.
	 * @phpstan-param list<string> $columns
	 * @param int    $non_unique Expected native uniqueness flag.
	 * @return true|WP_Error
	 */
	private function index( wpdb $owner, string $table, string $name, array $columns, int $non_unique ): true|WP_Error {
		$sql = $this->db( $owner, 'prepare', array( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $name ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $owner, 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return $this->failure();
		}
		foreach ( $rows as $row ) {
			if ( ! $this->native_row( $row ) || ! is_string( $row['Key_name'] ?? null ) || ! is_string( $row['Column_name'] ?? null ) || ! is_string( $row['Index_type'] ?? null ) || false === $this->integer( $row['Non_unique'] ?? null, false ) || false === $this->integer( $row['Seq_in_index'] ?? null ) || ! array_key_exists( 'Sub_part', $row ) || ( null !== $row['Sub_part'] && false === $this->integer( $row['Sub_part'] ) ) ) {
				return $this->failure();
			}
		}
		if ( count( $rows ) !== count( $columns ) ) {
			return $this->storage();
		}
		foreach ( $columns as $position => $column ) {
			$row = $rows[ $position ];
			if ( $name !== $row['Key_name'] || $column !== $row['Column_name'] || $non_unique !== $this->integer( $row['Non_unique'], false ) || $position + 1 !== $this->integer( $row['Seq_in_index'] ) || null !== $row['Sub_part'] || 'BTREE' !== strtoupper( $row['Index_type'] ) ) {
				return $this->storage();
			}
		}
		return true;
	}

	/**
	 * Lock the exact target primary row before any other transactional table read.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int   $id Target identity.
	 * @return array<string,scalar|null>|WP_Error
	 */
	private function collection( array $context, int $id ): array|WP_Error {
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $context['table'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return $this->failure();
		}
		if ( array() === $rows ) {
			return new WP_Error( 'rest_collection_not_found', __( 'Collection not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$row = $rows[0];
		if ( ! $this->native_row( $row ) || $this->integer( $row['id'] ?? null ) !== $id || false === $this->integer( $row['author_id'] ?? null, false ) || false === $this->integer( $row['bp_group_id'] ?? null, false ) ) {
			return $this->failure();
		}
		return $row;
	}

	/**
	 * Lock at most one direct child without moving or hydrating descendants.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int   $id Target parent.
	 * @return true|WP_Error
	 */
	private function childless( array $context, int $id ): true|WP_Error {
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT id, parent_id FROM %i WHERE parent_id = %d ORDER BY id ASC LIMIT 1 FOR UPDATE', $context['table'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return $this->failure();
		}
		if ( array() === $rows ) {
			return true;
		}
		$row = $rows[0];
		if ( ! $this->native_row( $row ) || 2 !== count( $row ) || false === $this->integer( $row['id'] ?? null ) || $this->integer( $row['parent_id'] ?? null ) !== $id ) {
			return $this->failure();
		}
		return new WP_Error( 'has_children', __( 'Cannot delete a collection that has subcollections. Please delete or move them first.', 'free-library' ), array( 'status' => 400 ) );
	}

	/**
	 * Remove only dependents and target, then reprove absence and original-row policy.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int   $id Target collection.
	 * @param int   $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function delete_locked( array $context, int $id, int $actor_id ): true|WP_Error {
		$row = $this->collection( $context, $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$allowed = $this->write_authority( $context, $row, $actor_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$childless = $this->childless( $context, $id );
		if ( is_wp_error( $childless ) ) {
			return $childless;
		}
		$deleted = $this->delete_relationships( $context, $id, $row, $actor_id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		$deleted = $this->delete_grants( $context, $id, $row, $actor_id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		$deleted = $this->delete_collection( $context, $id, $row, $actor_id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		$proof = $this->postimage( $context, $id );
		if ( is_wp_error( $proof ) ) {
			return $proof;
		}
		return $this->write_authority( $context, $row, $actor_id );
	}

	/**
	 * Delete exactly the target's direct memberships without a member census.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int                       $id Target collection.
	 * @param array<string,scalar|null> $original Locked collection preimage.
	 * @param int                       $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function delete_relationships( array $context, int $id, array $original, int $actor_id ): true|WP_Error {
		$owned = $this->write_authority( $context, $original, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'DELETE FROM %i WHERE collection_id = %d AND CONNECTION_ID() = %d AND @free_library_collection_deletion_owner = %s', $context['relations'], $id, $context['connection'], $context['token'] ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$affected = $this->db( $context['db'], 'query', array( $sql ) );
		if ( ! is_int( $affected ) || $affected < 0 ) {
			return $this->failure();
		}
		return $this->active( $context, $actor_id );
	}

	/**
	 * Delete only collection grants for the exact target tuple.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int                       $id Target collection.
	 * @param array<string,scalar|null> $original Locked collection preimage.
	 * @param int                       $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function delete_grants( array $context, int $id, array $original, int $actor_id ): true|WP_Error {
		$owned = $this->write_authority( $context, $original, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'DELETE FROM %i WHERE entity_type = %s AND entity_id = %d AND CONNECTION_ID() = %d AND @free_library_collection_deletion_owner = %s', $context['grants'], 'collection', $id, $context['connection'], $context['token'] ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$affected = $this->db( $context['db'], 'query', array( $sql ) );
		if ( ! is_int( $affected ) || $affected < 0 ) {
			return $this->failure();
		}
		return $this->active( $context, $actor_id );
	}

	/**
	 * Delete exactly one captured target after its dependent scopes are cleared.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int                       $id Target collection.
	 * @param array<string,scalar|null> $original Locked collection preimage.
	 * @param int                       $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function delete_collection( array $context, int $id, array $original, int $actor_id ): true|WP_Error {
		$owned = $this->write_authority( $context, $original, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'DELETE FROM %i WHERE id = %d AND CONNECTION_ID() = %d AND @free_library_collection_deletion_owner = %s', $context['table'], $id, $context['connection'], $context['token'] ) );
		if ( ! is_string( $sql ) || '' === $sql || 1 !== $this->db( $context['db'], 'query', array( $sql ) ) ) {
			return $this->failure();
		}
		return $this->active( $context, $actor_id );
	}

	/**
	 * Accept only exact empty native lists for all three bounded absence proofs.
	 *
	 * A present, malformed, non-list, oversized, null or failed result cannot prove
	 * absence. No pre-deletion member or invitation census is required.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param DeletionContext $context
	 * @param int   $id Deleted target.
	 * @return true|WP_Error
	 */
	private function postimage( array $context, int $id ): true|WP_Error {
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT id FROM %i WHERE id = %d LIMIT 1 FOR UPDATE', $context['table'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql || array() !== $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) ) ) {
			return $this->failure();
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT collection_id, item_id FROM %i WHERE collection_id = %d LIMIT 1 FOR UPDATE', $context['relations'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql || array() !== $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) ) ) {
			return $this->failure();
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT id FROM %i WHERE entity_type = %s AND entity_id = %d LIMIT 1 FOR UPDATE', $context['grants'], 'collection', $id ) );
		if ( ! is_string( $sql ) || '' === $sql || array() !== $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) ) ) {
			return $this->failure();
		}
		return true;
	}
}

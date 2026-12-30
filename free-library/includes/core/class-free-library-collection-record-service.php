<?php
/**
 * Checked creation and sparse update of one canonical collection row.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-own-works.php';

/**
 * Owns finite checked collection record writes, never post-commit presentation work.
 *
 * @phpstan-type RecordInput array{title:non-empty-string,description:string,term_id:int,parent_id:int,bp_group_id:int,display_mode:'items'|'subcollections',visibility:'public'|'private',sharing_token:string|null}
 * @phpstan-type RecordContext array{db:wpdb,table:string,connection:int,token:string}
 */
final class Free_Library_Collection_Record_Service {
	/** Bound normal base, -2, ... slug discovery without retrying an INSERT. */
	private const MAX_SLUG_PROBES = 200;

	/**
	 * Canonical optional group table selected only for this invocation.
	 *
	 * @var string|null
	 */
	private ?string $enrollment_table = null;

	/**
	 * Fix the finite operation for this invocation.
	 *
	 * @param bool $creating Whether this invocation creates a row.
	 */
	private function __construct( private readonly bool $creating ) {}

	/**
	 * Create one normalized collection through its finite owner.
	 *
	 * @param array<array-key,mixed> $input Internal normalized fields.
	 * @param int                    $actor_id Explicit current principal.
	 * @return array{id:int}|WP_Error
	 */
	public static function create( array $input, int $actor_id ): array|WP_Error {
		return ( new self( true ) )->create_record( $input, $actor_id );
	}

	/**
	 * Update one locked canonical collection through its finite owner.
	 *
	 * @param int                    $collection_id Exact target ID.
	 * @param array<array-key,mixed> $patch Internal normalized sparse patch.
	 * @param int                    $actor_id Explicit current principal.
	 * @return array{id:int}|WP_Error
	 */
	public static function update( int $collection_id, array $patch, int $actor_id ): array|WP_Error {
		return ( new self( false ) )->update_record( $collection_id, $patch, $actor_id );
	}

	/**
	 * Create one normalized collection and acknowledge its owned commit.
	 *
	 * @param array<array-key,mixed> $input Internal normalized fields only.
	 * @param int                    $actor_id Explicit current principal.
	 * @return array{id:int}|WP_Error
	 */
	private function create_record( array $input, int $actor_id ): array|WP_Error {
		if ( ! $this->valid_input( $input ) ) {
			return $this->failure();
		}
		$owner = $GLOBALS['wpdb'] ?? null;
		if ( ! $owner instanceof wpdb ) {
			return $this->failure();
		}
		try {
			$allowed = $this->authorize( $owner, $input, $actor_id );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			$table = Free_Library_Database::instance()->get_table_name( 'collections' );
			if ( ! is_string( $table ) || '' === $table || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$context = $this->admit( $owner, $table );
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
			$result = $this->insert_locked( $context, $input, $actor_id );
			if ( is_wp_error( $result ) ) {
				return $this->abort( $context, $result );
			}
			if ( true !== $this->state( $owner ) || ! $this->session( $context ) ) {
				return $this->abort( $context, $this->failure( 'unverified' ) );
			}
			$principal = $this->principal( $owner, $actor_id );
			if ( is_wp_error( $principal ) ) {
				return $this->abort( $context, $principal );
			}
			$committed = $this->db( $owner, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			if ( ! in_array( $committed, array( 0, 1 ), true ) || false !== $this->state( $owner ) || ! $this->session( $context ) ) {
				return $this->abort( $context, $this->failure( 'unverified' ) );
			}
			// A replacement principal cannot receive the committed target identity.
			return true === $this->principal( $owner, $actor_id ) ? $result : $this->failure( 'unverified' );
		} catch ( Throwable $error ) {
			return $this->abort( $context, $this->failure() );
		}
	}

	/**
	 * Update a sparse normalized patch under the exact target and parent locks.
	 *
	 * @param int                    $collection_id Target identity.
	 * @param array<array-key,mixed> $patch Internal patch.
	 * @param int                    $actor_id Current principal.
	 * @return array{id:int}|WP_Error
	 */
	private function update_record( int $collection_id, array $patch, int $actor_id ): array|WP_Error {
		if ( $collection_id <= 0 || ! $this->valid_patch( $patch ) ) {
			return $this->failure();
		}
		$owner = $GLOBALS['wpdb'] ?? null;
		if ( ! $owner instanceof wpdb ) {
			return $this->failure();
		}
		try {
			$allowed = $this->principal( $owner, $actor_id );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			$table = Free_Library_Database::instance()->get_table_name( 'collections' );
			if ( ! is_string( $table ) || '' === $table || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$context = $this->admit( $owner, $table );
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
			// This exact primary row is the first transactional data-table read.
			$raw = $this->read_row( $context, $collection_id );
			if ( null === $raw ) {
				return $this->abort( $context, new WP_Error( 'rest_collection_not_found', __( 'Collection not found.', 'free-library' ), array( 'status' => 404 ) ) );
			}
			if ( is_wp_error( $raw ) ) {
				return $this->abort( $context, $raw );
			}
			$normalized = $this->record_row( $raw );
			if ( is_wp_error( $normalized ) ) {
				return $this->abort( $context, $normalized );
			}
			$expected = array_replace( $raw, $patch );
			if ( 'public' === $expected['visibility'] ) {
				$expected['sharing_token'] = null;
			}
			$allowed = $this->update_authority( $context, $raw, $patch, $expected, $actor_id );
			if ( is_wp_error( $allowed ) ) {
				return $this->abort( $context, $allowed );
			}
			$parent = $this->hierarchy( $context, $collection_id, (int) $expected['parent_id'], $actor_id );
			if ( is_wp_error( $parent ) ) {
				return $this->abort( $context, $parent );
			}
			$now = current_time( 'mysql' );
			if ( ! $this->valid_time( $now ) ) {
				return $this->abort( $context, $this->failure() );
			}
			$expected['date_modified'] = $now;
			$allowed                   = $this->update_authority( $context, $raw, $patch, $expected, $actor_id, $parent );
			if ( is_wp_error( $allowed ) ) {
				return $this->abort( $context, $allowed );
			}
			if ( isset( $patch['bp_group_id'] ) && $patch['bp_group_id'] > 0 ) {
				$enrolled = $this->enroll_group( $context, $patch['bp_group_id'], $actor_id );
				if ( is_wp_error( $enrolled ) ) {
					return $this->abort( $context, $enrolled );
				}
			}
			if ( true !== $this->state( $owner ) || ! $this->session( $context ) ) {
				return $this->abort( $context, $this->failure( 'unverified' ) );
			}
			$written = $this->write_update( $context, $collection_id, $patch, $expected );
			if ( is_wp_error( $written ) ) {
				return $this->abort( $context, $written );
			}
			if ( true !== $this->state( $owner ) || ! $this->session( $context ) ) {
				return $this->abort( $context, $this->failure( 'unverified' ) );
			}
			$postimage = $this->read_row( $context, $collection_id );
			$canonical = $this->record_row( $expected );
			if ( null === $postimage || is_wp_error( $postimage ) || is_wp_error( $canonical ) || $this->record_row( $postimage ) !== $canonical ) {
				return $this->abort( $context, $this->failure() );
			}
			$allowed = $this->update_authority( $context, $raw, $patch, $expected, $actor_id, $parent );
			if ( is_wp_error( $allowed ) ) {
				return $this->abort( $context, $allowed );
			}
			if ( isset( $patch['bp_group_id'] ) && $patch['bp_group_id'] > 0 ) {
				$enrolled = $this->enroll_group( $context, $patch['bp_group_id'], $actor_id );
				if ( is_wp_error( $enrolled ) ) {
					return $this->abort( $context, $enrolled );
				}
			}
			if ( true !== $this->state( $owner ) || ! $this->session( $context ) ) {
				return $this->abort( $context, $this->failure( 'unverified' ) );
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
	 * Validate only admitted sparse internal fields before touching storage.
	 *
	 * @param array<array-key,mixed> $patch Candidate patch.
	 * @return bool
	 * @phpstan-assert-if-true array<string,int|string> $patch
	 */
	private function valid_patch( array $patch ): bool {
		foreach ( $patch as $field => $value ) {
			switch ( $field ) {
				case 'title':
					if ( ! is_string( $value ) || '' === $value ) {
						return false;
					}
					break;
				case 'description':
				case 'sharing_token':
					if ( ! is_string( $value ) ) {
						return false;
					}
					break;
				case 'term_id':
				case 'parent_id':
				case 'bp_group_id':
					if ( ! is_int( $value ) || $value < 0 ) {
						return false;
					}
					break;
				case 'display_mode':
					if ( ! in_array( $value, array( 'items', 'subcollections' ), true ) ) {
						return false;
					}
					break;
				case 'visibility':
					if ( ! in_array( $value, array( 'public', 'private' ), true ) ) {
						return false;
					}
					break;
				default:
					return false;
			}
		}
		return true;
	}

	/**
	 * Read only an exact primary row, preserving legitimate absence.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param int   $id Requested identity.
	 * @return array<string,scalar|null>|null|WP_Error
	 */
	private function read_row( array $context, int $id ): array|null|WP_Error {
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $context['table'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return $this->failure();
		}
		if ( array() === $rows ) {
			return null;
		}
		if ( ! $this->native_row( $rows[0] ) || $this->integer( $rows[0]['id'] ?? null ) !== $id ) {
			return $this->failure();
		}
		return $rows[0];
	}

	/**
	 * Validate a captured full record and normalize only known integer fields.
	 *
	 * @param array<string,scalar|null> $row Raw row.
	 * @return array<string,scalar|null>|WP_Error
	 */
	private function record_row( array $row ): array|WP_Error {
		foreach ( array( 'id', 'author_id', 'term_id', 'parent_id', 'bp_group_id' ) as $field ) {
			$value = $this->integer( $row[ $field ] ?? null, 'id' === $field );
			if ( false === $value ) {
				return $this->failure();
			}
			$row[ $field ] = $value;
		}
		foreach ( array( 'title', 'slug', 'display_mode', 'date_created', 'date_modified' ) as $field ) {
			if ( ! array_key_exists( $field, $row ) || ! is_string( $row[ $field ] ) ) {
				return $this->failure();
			}
		}
		foreach ( array( 'description', 'visibility', 'sharing_token' ) as $field ) {
			if ( ! array_key_exists( $field, $row ) || ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) ) {
				return $this->failure();
			}
		}
		return $row;
	}

	/**
	 * Lock the resolved chain and reject cycles or an unresolved bounded traversal.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param int   $target Target ID.
	 * @param int   $parent_id Resolved parent ID.
	 * @param int   $actor_id Current principal.
	 * @return array<string,scalar|null>|null|WP_Error
	 */
	private function hierarchy( array $context, int $target, int $parent_id, int $actor_id ): array|null|WP_Error {
		$seen      = array();
		$immediate = null;
		for ( $visited = 0; $parent_id > 0 && $visited < 256; ++$visited ) {
			if ( $target === $parent_id || isset( $seen[ $parent_id ] ) ) {
				return new WP_Error( 'collection_parent_cycle', __( 'The selected parent would create a circular collection hierarchy.', 'free-library' ), array( 'status' => 409 ) );
			}
			$seen[ $parent_id ] = true;
			$row                = $this->read_row( $context, $parent_id );
			if ( null === $row ) {
				return 0 === $visited ? $this->parent_forbidden() : $this->failure();
			}
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			$next = $this->integer( $row['parent_id'] ?? null, false );
			if ( false === $next ) {
				return $this->failure();
			}
			if ( 0 === $visited ) {
				if ( false === $this->integer( $row['author_id'] ?? null, false ) || false === $this->integer( $row['bp_group_id'] ?? null, false ) ) {
					return $this->failure();
				}
				$allowed = $this->manage_parent( $context['db'], $row, $actor_id );
				if ( is_wp_error( $allowed ) ) {
					return $allowed;
				}
				$immediate = $row;
			}
			$parent_id = $next;
		}
		if ( $parent_id > 0 ) {
			if ( $target === $parent_id || isset( $seen[ $parent_id ] ) ) {
				return new WP_Error( 'collection_parent_cycle', __( 'The selected parent would create a circular collection hierarchy.', 'free-library' ), array( 'status' => 409 ) );
			}
			return new WP_Error( 'collection_parent_depth', __( 'The selected collection hierarchy is too deep.', 'free-library' ), array( 'status' => 409 ) );
		}
		return $immediate;
	}

	/**
	 * Reprove sparse-operation policy against the original locked target.
	 *
	 * @param array                          $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param array<string,scalar|null>      $original Original target row.
	 * @param array<string,int|string>       $patch Submitted sparse fields.
	 * @param array<string,scalar|null>      $resolved Resolved planned fields.
	 * @param int                            $actor_id Explicit principal.
	 * @param array<string,scalar|null>|null $parent_row Retained immediate parent preimage.
	 * @return true|WP_Error
	 */
	private function update_authority( array $context, array $original, array $patch, array $resolved, int $actor_id, ?array $parent_row = null ): true|WP_Error {
		$owner          = $context['db'];
		$target         = $this->integer( $original['id'] ?? null );
		$group_id       = $this->integer( $resolved['bp_group_id'] ?? null, false );
		$original_group = $this->integer( $original['bp_group_id'] ?? null, false );
		if ( false === $target || false === $group_id || false === $original_group ) {
			return $this->failure();
		}
		$group_changed = isset( $patch['bp_group_id'] ) && $group_id !== $original_group;
		$previous      = null;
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
				return $this->principal_forbidden();
			}
			$outcome = true;
			if ( true !== free_library_user_can_manage_collection( (object) $original ) ) {
				$outcome = $this->principal_forbidden();
			} elseif ( $group_changed && $original_group > 0 && ! current_user_can( 'manage_options' ) && ! free_library_user_can_manage_group( $original_group ) && ! free_library_is_editor_or_admin() ) {
				$outcome = $this->group_forbidden();
			} elseif ( isset( $patch['bp_group_id'] ) && $group_id > 0 && ! current_user_can( 'manage_options' ) && ! free_library_user_can_manage_group( $group_id ) ) {
				$outcome = $this->group_forbidden();
			} elseif ( isset( $patch['visibility'] ) && 'public' === $patch['visibility'] && ! free_library_is_editor_or_admin() && ! ( $group_id > 0 && free_library_user_can_manage_group( $group_id ) ) ) {
				$outcome = $this->public_forbidden();
			}
			if ( get_current_user_id() !== $actor_id ) {
				return $this->principal_forbidden();
			}
			if ( is_wp_error( $outcome ) ) {
				return $outcome;
			}
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean             = $this->clean( $owner );
			$owner->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$owner->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return $this->failure();
				}
			}
			if ( ! $clean || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
		}
		return null === $parent_row ? true : $this->manage_parent( $owner, $parent_row, $actor_id );
	}

	/**
	 * Check immediate-parent policy before traversing its ancestors.
	 *
	 * @param wpdb                      $owner Captured owner.
	 * @param array<string,scalar|null> $parent_row Locked immediate parent.
	 * @param int                       $actor_id Explicit current principal.
	 * @return true|WP_Error
	 */
	private function manage_parent( wpdb $owner, array $parent_row, int $actor_id ): true|WP_Error {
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
				return $this->principal_forbidden();
			}
			$allowed = free_library_user_can_manage_collection( (object) $parent_row );
			if ( get_current_user_id() !== $actor_id ) {
				return $this->principal_forbidden();
			}
			return true === $allowed ? true : $this->parent_forbidden();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean             = $this->clean( $owner );
			$owner->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$owner->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return $this->failure();
				}
			}
			if ( ! $clean || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
		}
	}

	/**
	 * Write only explicit finite fields, the modification time and public token revocation.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param int                       $id Target ID.
	 * @param array<string,int|string>  $patch Sparse patch.
	 * @param array<string,scalar|null> $expected Full planned postimage.
	 * @return true|WP_Error
	 */
	private function write_update( array $context, int $id, array $patch, array $expected ): true|WP_Error {
		$assignments = array();
		$values      = array( $context['table'] );
		foreach ( array( 'title', 'description', 'term_id', 'parent_id', 'bp_group_id', 'display_mode', 'visibility', 'sharing_token', 'date_modified' ) as $field ) {
			if ( ! array_key_exists( $field, $patch ) && 'date_modified' !== $field && ! ( 'sharing_token' === $field && 'public' === $expected['visibility'] ) ) {
				continue;
			}
			$value         = $expected[ $field ];
			$placeholder   = null === $value ? 'NULL' : ( in_array( $field, array( 'term_id', 'parent_id', 'bp_group_id' ), true ) ? '%d' : '%s' );
			$assignments[] = $field . ' = ' . $placeholder;
			if ( null !== $value ) {
				$values[] = $value;
			}
		}
		$sql = $this->db( $context['db'], 'prepare', array_merge( array( 'UPDATE %i SET ' . implode( ', ', $assignments ) . ' WHERE id = %d AND CONNECTION_ID() = %d AND @free_library_collection_record_owner = %s' ), $values, array( $id, $context['connection'], $context['token'] ) ) );
		if ( ! is_string( $sql ) || '' === $sql || ! in_array( $this->db( $context['db'], 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return $this->failure();
		}
		return true;
	}

	/**
	 * Validate the exact internal record before any creation DML.
	 *
	 * @param array<array-key,mixed> $input Candidate record.
	 * @return bool
	 * @phpstan-assert-if-true RecordInput $input
	 */
	private function valid_input( array $input ): bool {
		$keys = array( 'title', 'description', 'term_id', 'parent_id', 'bp_group_id', 'display_mode', 'visibility', 'sharing_token' );
		if ( count( $input ) !== count( $keys ) || array_diff( $keys, array_keys( $input ) ) ) {
			return false;
		}
		if ( ! is_string( $input['title'] ) || '' === $input['title'] || ! is_string( $input['description'] ) || ( null !== $input['sharing_token'] && ! is_string( $input['sharing_token'] ) ) ) {
			return false;
		}
		foreach ( array( 'term_id', 'parent_id', 'bp_group_id' ) as $key ) {
			if ( ! is_int( $input[ $key ] ) || $input[ $key ] < 0 ) {
				return false;
			}
		}
		return in_array( $input['display_mode'], array( 'items', 'subcollections' ), true ) && in_array( $input['visibility'], array( 'public', 'private' ), true );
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
	 * Check a finite call on the captured object and contain its diagnostics.
	 *
	 * @param wpdb         $owner Captured database object.
	 * @param string       $method Finite method.
	 * @param array<mixed> $arguments Arguments.
	 * @return mixed
	 */
	private function db( wpdb $owner, string $method, array $arguments ): mixed {
		if ( ! $this->same_object( $owner ) ) {
			return $this->failure();
		}
		$previous = null;
		try {
			$previous = $owner->suppress_errors( true );
			if ( ! $this->valid_suppression( $previous ) || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
			$owner->last_error = '';
			$result            = $owner->$method( ...$arguments );
			return '' === $owner->last_error && $this->same_object( $owner ) ? $result : $this->failure();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$owner->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$owner->suppress_errors( $previous );
					if ( ! $this->same_object( $owner ) ) {
						return $this->failure();
					}
				} catch ( Throwable $error ) {
					return $this->failure();
				}
			}
		}
	}

	/**
	 * Admit only checked current transactional storage and one exact native key.
	 *
	 * @param wpdb   $owner Captured database object.
	 * @param string $table Canonical collections table.
	 * @return RecordContext|WP_Error
	 */
	private function admit( wpdb $owner, string $table ): array|WP_Error {
		$autocommit = $this->db( $owner, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== $this->state( $owner ) ) {
			return $this->failure();
		}
		$ready = $this->transactional_table( $owner, $table );
		if ( is_wp_error( $ready ) ) {
			return $ready;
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
		$sql = $this->db( $owner, 'prepare', array( 'SET @free_library_collection_record_owner = %s', $token ) );
		if ( ! is_string( $sql ) || '' === $sql || ! in_array( $this->db( $owner, 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return $this->failure();
		}
		$context    = array(
			'db'         => $owner,
			'table'      => $table,
			'connection' => $connection,
			'token'      => $token,
		);
		$autocommit = $this->db( $owner, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		return in_array( $autocommit, array( 1, '1' ), true ) && false === $this->state( $owner ) && $this->session( $context ) ? $context : $this->failure();
	}

	/**
	 * Fence positive group enrollment after the existing collection hierarchy locks.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param int   $group_id Explicit positive enrollment target.
	 * @param int   $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function enroll_group( array $context, int $group_id, int $actor_id ): true|WP_Error {
		$owned = $this->enrollment_active( $context, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$table = $this->enrollment_name( $context['db'], $actor_id );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$owned = $this->enrollment_active( $context, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$ready = $this->transactional_table( $context['db'], $table );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$owned = $this->enrollment_active( $context, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT id FROM %i FORCE INDEX (PRIMARY) WHERE id = %d LIMIT 2 FOR UPDATE', $table, $group_id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows  = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		$owned = $this->enrollment_active( $context, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return $this->failure();
		}
		if ( array() === $rows ) {
			return $this->group_forbidden();
		}
		if ( ! is_array( $rows[0] ) || array( 'id' ) !== array_keys( $rows[0] ) || $this->integer( $rows[0]['id'] ) !== $group_id ) {
			return $this->failure();
		}
		return true;
	}

	/**
	 * Resolve and retain only this invocation's canonical provider table identity.
	 *
	 * @param wpdb $owner Captured database.
	 * @param int  $actor_id Current principal.
	 * @return non-empty-string|WP_Error
	 */
	private function enrollment_name( wpdb $owner, int $actor_id ): string|WP_Error {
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
				return $this->principal_forbidden();
			}
			$table = Free_Library_Group_Adapter::collection_enrollment_table();
			if ( ! $this->clean( $owner ) ) {
				return $this->failure();
			}
			if ( get_current_user_id() !== $actor_id ) {
				return $this->principal_forbidden();
			}
			if ( null === $table ) {
				return $this->storage();
			}
			if ( ! $this->valid_enrollment_name( $table ) || ( null !== $this->enrollment_table && $this->enrollment_table !== $table ) ) {
				return $this->failure();
			}
			$this->enrollment_table = $table;
			return $table;
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean             = $this->clean( $owner );
			$owner->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$restored = $owner->suppress_errors( $previous );
					if ( ! $this->valid_suppression( $restored ) || ! $this->clean( $owner ) ) {
						return $this->failure();
					}
				} catch ( Throwable $error ) {
					return $this->failure();
				}
			}
			if ( ! $clean || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
		}
	}

	/**
	 * Check the actual adapter result without coercing a provider identifier.
	 *
	 * @param mixed $value Native adapter return.
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $value
	 */
	private function valid_enrollment_name( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $value );
	}

	/**
	 * Prove active ownership and the same positive principal across group boundaries.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param int   $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function enrollment_active( array $context, int $actor_id ): true|WP_Error {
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
	 * Prove passive InnoDB storage with one complete native BTREE primary key.
	 *
	 * @param wpdb   $owner Captured database.
	 * @param string $table Exact canonical table.
	 * @return true|WP_Error
	 */
	private function transactional_table( wpdb $owner, string $table ): true|WP_Error {
		$sql = $this->db( $owner, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$engine = $this->db( $owner, 'get_var', array( $sql ) );
		if ( is_wp_error( $engine ) ) {
			return $engine;
		}
		if ( ! is_string( $engine ) || 'innodb' !== strtolower( $engine ) ) {
			return $this->storage();
		}
		$sql = $this->db( $owner, 'prepare', array( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'PRIMARY' ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$index = $this->db( $owner, 'get_results', array( $sql, ARRAY_A ) );
		if ( is_wp_error( $index ) ) {
			return $index;
		}
		if ( ! is_array( $index ) || ! array_is_list( $index ) || 1 !== count( $index ) || ! $this->native_row( $index[0] ) || 'PRIMARY' !== ( $index[0]['Key_name'] ?? null ) || 'id' !== ( $index[0]['Column_name'] ?? null ) || 0 !== $this->integer( $index[0]['Non_unique'] ?? null, false ) || 1 !== $this->integer( $index[0]['Seq_in_index'] ?? null ) || ! array_key_exists( 'Sub_part', $index[0] ) || null !== $index[0]['Sub_part'] || 'BTREE' !== ( $index[0]['Index_type'] ?? null ) ) {
			return $this->storage();
		}
		return true;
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
	 * @phpstan-param RecordContext $context
	 * @return bool
	 * @phpstan-impure
	 */
	private function session( array $context ): bool {
		return $this->same_object( $context['db'] ) && $this->integer( $this->db( $context['db'], 'get_var', array( 'SELECT CONNECTION_ID()' ) ) ) === $context['connection'] && $this->db( $context['db'], 'get_var', array( 'SELECT @free_library_collection_record_owner' ) ) === $context['token'];
	}

	/**
	 * Roll back only a positively identified active owned transaction.
	 *
	 * @param array    $context Captured ownership.
	 * @phpstan-param RecordContext $context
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
	 * Reprove current-principal and existing group/public/parent authority.
	 *
	 * @param wpdb                           $owner Captured database object.
	 * @param array                          $input Normalized fields.
	 * @phpstan-param RecordInput $input
	 * @param int                            $actor_id Explicit current principal.
	 * @param array<string,scalar|null>|null $parent_row Fresh locked parent, if any.
	 * @return true|WP_Error
	 */
	private function authorize( wpdb $owner, array $input, int $actor_id, ?array $parent_row = null ): true|WP_Error {
		if ( ! $this->same_object( $owner ) ) {
			return $this->failure();
		}
		$previous = null;
		try {
			$previous = $owner->suppress_errors( true );
			if ( ! $this->valid_suppression( $previous ) ) {
				return $this->failure();
			}
			$owner->last_error = '';
			if ( $actor_id <= 0 || get_current_user_id() !== $actor_id ) {
				return $this->principal_forbidden();
			}
			$outcome = true;
			if ( $input['bp_group_id'] > 0 && ! current_user_can( 'manage_options' ) && ! free_library_user_can_manage_group( $input['bp_group_id'] ) ) {
				$outcome = $this->group_forbidden();
			} elseif ( 'public' === $input['visibility'] && ! free_library_is_editor_or_admin() && ! ( $input['bp_group_id'] > 0 && free_library_user_can_manage_group( $input['bp_group_id'] ) ) ) {
				$outcome = $this->public_forbidden();
			} elseif ( null !== $parent_row && ! free_library_user_can_manage_collection( (object) $parent_row ) ) {
				$outcome = $this->parent_forbidden();
			}
			return get_current_user_id() === $actor_id ? $outcome : $this->principal_forbidden();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean             = $this->clean( $owner );
			$owner->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$owner->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return $this->failure();
				}
			}
			if ( ! $clean || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
		}
	}

	/**
	 * Recheck only current-principal identity at the final completion boundaries.
	 *
	 * @param wpdb $owner Captured database object.
	 * @param int  $actor_id Explicit principal.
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
			return $actor_id > 0 && get_current_user_id() === $actor_id ? true : $this->principal_forbidden();
		} catch ( Throwable $error ) {
			return $this->failure();
		} finally {
			$clean             = $this->clean( $owner );
			$owner->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$owner->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return $this->failure();
				}
			}
			if ( ! $clean || ! $this->same_object( $owner ) ) {
				return $this->failure();
			}
		}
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
	 * Check the slug filter's native string result, including a valid empty base.
	 *
	 * @param mixed $value Native response.
	 * @return bool
	 */
	private function valid_base( mixed $value ): bool {
		return is_string( $value );
	}

	/**
	 * Inspect callback diagnostics and object continuity at their native boundary.
	 *
	 * @param wpdb $owner Captured database object.
	 * @return bool
	 */
	private function clean( wpdb $owner ): bool {
		return '' === $owner->last_error && $this->same_object( $owner );
	}

	/**
	 * Lock and validate only the requested parent's exact primary row.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param int   $id Parent ID.
	 * @return array<string,scalar|null>|WP_Error
	 */
	private function parent_row( array $context, int $id ): array|WP_Error {
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $context['table'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return $this->failure();
		}
		if ( array() === $rows ) {
			return $this->parent_forbidden();
		}
		$row = $rows[0];
		if ( ! $this->native_row( $row ) || $this->integer( $row['id'] ?? null ) !== $id || false === $this->integer( $row['author_id'] ?? null, false ) || false === $this->integer( $row['bp_group_id'] ?? null, false ) ) {
			return $this->failure();
		}
		return $row;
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
	 * Evaluate authority with a fresh locked parent when one was submitted.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param array $input Normalized fields.
	 * @phpstan-param RecordInput $input
	 * @param int   $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function locked_authority( array $context, array $input, int $actor_id ): true|WP_Error {
		$parent_row = null;
		if ( $input['parent_id'] > 0 ) {
			$parent_row = $this->parent_row( $context, $input['parent_id'] );
			if ( is_wp_error( $parent_row ) ) {
				return $parent_row;
			}
		}
		$allowed = $this->authorize( $context['db'], $input, $actor_id, $parent_row );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		return $input['bp_group_id'] > 0 ? $this->enroll_group( $context, $input['bp_group_id'], $actor_id ) : true;
	}

	/**
	 * Find a bounded normal slug without retrying an insert or choosing a fallback.
	 *
	 * @param array  $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param string $title Submitted title.
	 * @param string $visibility Who sees the collection, or nothing where that is a matter of a group.
	 * @return string|WP_Error
	 */
	private function slug( array $context, string $title, string $visibility ): string|WP_Error {
		$base = Free_Library_Own_Works::address( sanitize_title( $title ), $visibility, 'collection' );
		if ( ! $this->valid_base( $base ) ) {
			return $this->failure();
		}
		// A punctuation-only title sanitises to nothing: the empty slug is not
		// addressable by the route and breaks list readers, so use a neutral base.
		if ( '' === $base ) {
			$base = 'collection';
		}
		for ( $probe = 0; $probe < self::MAX_SLUG_PROBES; ++$probe ) {
			$slug = 0 === $probe ? $base : $base . '-' . ( $probe + 1 );
			$sql  = $this->db( $context['db'], 'prepare', array( 'SELECT id FROM %i WHERE slug = %s LIMIT 2', $context['table'], $slug ) );
			if ( ! is_string( $sql ) || '' === $sql ) {
				return $this->failure();
			}
			$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
			if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
				return $this->failure();
			}
			if ( array() === $rows ) {
				return $slug;
			}
			if ( ! is_array( $rows[0] ) || array( 'id' ) !== array_keys( $rows[0] ) || false === $this->integer( $rows[0]['id'] ) ) {
				return $this->failure();
			}
		}
		return $this->failure();
	}

	/**
	 * Insert one complete known preimage and prove it before owned completion.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param RecordContext $context
	 * @param array $input Normalized fields.
	 * @phpstan-param RecordInput $input
	 * @param int   $actor_id Current principal.
	 * @return array{id:int}|WP_Error
	 */
	private function insert_locked( array $context, array $input, int $actor_id ): array|WP_Error {
		$allowed = $this->locked_authority( $context, $input, $actor_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$slug = $this->slug( $context, $input['title'], $input['bp_group_id'] > 0 ? '' : $input['visibility'] );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}
		$now = current_time( 'mysql' );
		if ( ! $this->valid_time( $now ) ) {
			return $this->failure();
		}
		$allowed = $this->locked_authority( $context, $input, $actor_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( true !== $this->state( $context['db'] ) || ! $this->session( $context ) ) {
			return $this->failure( 'unverified' );
		}
		$known             = array_merge(
			$input,
			array(
				'slug'          => $slug,
				'author_id'     => $actor_id,
				'date_created'  => $now,
				'date_modified' => $now,
			)
		);
		$values            = array( $known['title'], $slug, $known['description'], $actor_id, $known['term_id'], $known['parent_id'], $known['bp_group_id'], $known['display_mode'], $known['visibility'] );
		$token_placeholder = null === $known['sharing_token'] ? 'NULL' : '%s';
		if ( null !== $known['sharing_token'] ) {
			$values[] = $known['sharing_token'];
		}
		$values = array_merge( $values, array( $now, $now, $context['connection'], $context['token'] ) );
		$sql    = $this->db( $context['db'], 'prepare', array_merge( array( 'INSERT INTO %i (title, slug, description, author_id, term_id, parent_id, bp_group_id, display_mode, visibility, sharing_token, date_created, date_modified) SELECT %s, %s, %s, %d, %d, %d, %d, %s, %s, ' . $token_placeholder . ', %s, %s WHERE CONNECTION_ID() = %d AND @free_library_collection_record_owner = %s', $context['table'] ), $values ) );
		if ( ! is_string( $sql ) || '' === $sql || 1 !== $this->db( $context['db'], 'query', array( $sql ) ) ) {
			return $this->failure();
		}
		$id = $this->integer( $context['db']->insert_id );
		if ( false === $id || ! $this->session( $context ) || true !== $this->state( $context['db'] ) ) {
			return $this->failure( 'unverified' );
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $context['table'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || 1 !== count( $rows ) || ! $this->native_row( $rows[0] ) || $this->integer( $rows[0]['id'] ?? null ) !== $id ) {
			return $this->failure();
		}
		foreach ( $known as $field => $expected ) {
			if ( ! array_key_exists( $field, $rows[0] ) ) {
				return $this->failure();
			}
			$actual = in_array( $field, array( 'author_id', 'term_id', 'parent_id', 'bp_group_id' ), true ) ? $this->integer( $rows[0][ $field ], false ) : $rows[0][ $field ];
			if ( $actual !== $expected ) {
				return $this->failure();
			}
		}
		$allowed = $this->locked_authority( $context, $input, $actor_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		return $this->session( $context ) && true === $this->state( $context['db'] ) ? array( 'id' => $id ) : $this->failure( 'unverified' );
	}

	/**
	 * Validate the clock result before binding known persisted fields.
	 *
	 * @param mixed $value Native clock result.
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $value
	 */
	private function valid_time( mixed $value ): bool {
		return is_string( $value ) && '' !== $value;
	}

	/**
	 * Return the finite operation failure without a guessed durable identity.
	 *
	 * @param string|null $outcome Optional transaction outcome.
	 * @return WP_Error
	 */
	private function failure( ?string $outcome = null ): WP_Error {
		$data = array( 'status' => 500 );
		if ( null !== $outcome ) {
			$data['transaction_outcome'] = $outcome;
		}
		return new WP_Error( 'db_error', $this->creating ? __( 'The collection could not be created.', 'free-library' ) : __( 'The collection could not be updated.', 'free-library' ), $data );
	}

	/**
	 * Neutral missing or incompatible storage.
	 *
	 * @return WP_Error
	 */
	private function storage(): WP_Error {
		return new WP_Error( 'collection_storage_unavailable', __( 'The collection storage is not ready.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Invalid current-principal authority.
	 *
	 * @return WP_Error
	 */
	private function principal_forbidden(): WP_Error {
		return $this->creating ? new WP_Error( 'rest_forbidden', __( 'You do not have permission to create this collection.', 'free-library' ), array( 'status' => 403 ) ) : new WP_Error( 'forbidden', __( 'You do not have permission to manage this collection.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Denied submitted group attachment.
	 *
	 * @return WP_Error
	 */
	private function group_forbidden(): WP_Error {
		return new WP_Error( 'forbidden', __( 'You do not have permission to attach collections to this group.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Denied public creation.
	 *
	 * @return WP_Error
	 */
	private function public_forbidden(): WP_Error {
		return new WP_Error( 'forbidden', __( 'Only Library editors or group managers may publish collections.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Missing or denied locked parent.
	 *
	 * @return WP_Error
	 */
	private function parent_forbidden(): WP_Error {
		return new WP_Error( 'rest_parent_collection_forbidden', __( 'You do not have permission to use the selected parent collection.', 'free-library' ), array( 'status' => 403 ) );
	}
}

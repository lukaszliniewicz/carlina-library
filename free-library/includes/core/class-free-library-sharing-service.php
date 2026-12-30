<?php
/**
 * Checked finite item and collection invitations and secret-link changes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Sharing_Token' ) ) {
	require_once __DIR__ . '/class-free-library-sharing-token.php';
}

require_once __DIR__ . '/class-free-library-share-notification-store.php';

/**
 * Owns only scoped sharing records and their checked transaction completion.
 *
 * @phpstan-type SharingIntent array{scope:'share',user_ids:list<positive-int>,token_action:'none'|'create'|'rotate'|'revoke'}|array{scope:'user',user_id:positive-int}|array{scope:'all'}
 * @phpstan-type SharingContext array{db:wpdb,table:string,grants:string,notifications:string,connection:int,token:string}
 */
final class Free_Library_Sharing_Service {
	/**
	 * Whether this invocation produced a new durable event.
	 *
	 * @var bool
	 */
	private bool $notification_added = false;
	/**
	 * Bind one invocation to its admitted immutable entity kind.
	 *
	 * @param 'item'|'collection' $entity_type Fixed entity kind.
	 * @param bool                $notify      Whether new recipients are told.
	 */
	private function __construct( private readonly string $entity_type, private readonly bool $notify = true ) {}

	/**
	 * Mutate only the exact sharing intent and acknowledge its owned commit.
	 *
	 * @param string                 $entity_type Fixed entity kind.
	 * @param int                    $id Target identity.
	 * @param array<array-key,mixed> $intent Internal normalized intent.
	 * @param int                    $actor_id Explicit current principal.
	 * @param bool                   $notify Whether new recipients are told.
	 * @return array{id:int,token_changed?:bool}|WP_Error
	 */
	public static function mutate( string $entity_type, int $id, array $intent, int $actor_id, bool $notify = true ): array|WP_Error {
		if ( ! in_array( $entity_type, array( 'item', 'collection' ), true ) ) {
			return new WP_Error( 'db_error', __( 'The sharing could not be updated.', 'free-library' ), array( 'status' => 500 ) );
		}
		return ( new self( $entity_type, $notify ) )->mutate_record( $id, $intent, $actor_id );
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
	 * @phpstan-param SharingContext $context
	 * @return bool
	 * @phpstan-impure
	 */
	private function session( array $context ): bool {
		return $this->same_object( $context['db'] ) && $this->integer( $this->db( $context['db'], 'get_var', array( 'SELECT CONNECTION_ID()' ) ) ) === $context['connection'] && $this->db( $context['db'], 'get_var', array( 'SELECT @free_library_sharing_owner' ) ) === $context['token'];
	}

	/**
	 * Roll back only a positively identified active owned transaction.
	 *
	 * @param array    $context Captured ownership.
	 * @phpstan-param SharingContext $context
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
	 * Validate, admit, lock and complete one finite invocation.
	 *
	 * @param int                    $id Target identity.
	 * @param array<array-key,mixed> $intent Internal intent.
	 * @param int                    $actor_id Current principal.
	 * @return array{id:int,token_changed?:bool}|WP_Error
	 */
	private function mutate_record( int $id, array $intent, int $actor_id ): array|WP_Error {
		if ( $id <= 0 || ! $this->valid_intent( $intent ) ) {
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
			$context = $this->admit( $owner, $tables['table'], $tables['grants'], $tables['notifications'] );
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
			$result = $this->mutate_locked( $context, $id, $intent, $actor_id );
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
			if ( true !== $this->principal( $owner, $actor_id ) ) {
				return $this->failure( 'unverified' );
			}
			if ( $this->notification_added ) {
				$this->kick();
			}
			return 'item' === $this->entity_type ? array(
				'id'            => $id,
				'token_changed' => $result,
			) : array( 'id' => $id );
		} catch ( Throwable $error ) {
			return $this->abort( $context, $this->failure() );
		}
	}

	/**
	 * Contain wakeup failure after durable grant and event completion.
	 *
	 * @return void
	 */
	private function kick(): void {
		if ( ! class_exists( 'Free_Library_Share_Notification_Queue' ) ) {
			return;
		}
		try {
			Free_Library_Share_Notification_Queue::kick();
		} catch ( Throwable $error ) {
			// The periodic sweep recovers wakeup failure after durable completion.
			return;
		}
	}

	/**
	 * Admit only the exact already-normalized internal union.
	 *
	 * @param array<array-key,mixed> $intent Candidate intent.
	 * @return bool
	 * @phpstan-assert-if-true SharingIntent $intent
	 */
	private function valid_intent( array $intent ): bool {
		if ( 'all' === ( $intent['scope'] ?? null ) ) {
			return 1 === count( $intent );
		}
		if ( 'user' === ( $intent['scope'] ?? null ) ) {
			return 2 === count( $intent ) && isset( $intent['user_id'] ) && is_int( $intent['user_id'] ) && $intent['user_id'] > 0;
		}
		if ( 'share' !== ( $intent['scope'] ?? null ) || 3 !== count( $intent ) || ! isset( $intent['user_ids'], $intent['token_action'] ) || ! is_array( $intent['user_ids'] ) || ! array_is_list( $intent['user_ids'] ) || count( $intent['user_ids'] ) > 200 || ! in_array( $intent['token_action'], 'item' === $this->entity_type ? array( 'none', 'create', 'rotate', 'revoke' ) : array( 'none', 'rotate', 'revoke' ), true ) ) {
			return false;
		}
		$previous = 0;
		foreach ( $intent['user_ids'] as $id ) {
			if ( ! is_int( $id ) || $id <= $previous ) {
				return false;
			}
			$previous = $id;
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
	 * Resolve only the two passive canonical table names under checked diagnostics.
	 *
	 * @param wpdb $owner Captured database.
	 * @param int  $actor_id Explicit current actor.
	 * @return array{table:string,grants:string,notifications:string}|WP_Error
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
			$table = Free_Library_Database::instance()->get_table_name( 'item' === $this->entity_type ? 'items' : 'collections' );
			if ( ! $this->clean( $owner ) || ! is_string( $table ) || '' === $table ) {
				return $this->failure();
			}
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			$grants = Free_Library_Database::instance()->get_table_name( 'shared_access' );
			if ( ! $this->clean( $owner ) || ! is_string( $grants ) || '' === $grants ) {
				return $this->failure();
			}
			$notifications = Free_Library_Database::instance()->get_table_name( 'share_notifications' );
			if ( ! $this->clean( $owner ) || ! is_string( $notifications ) || '' === $notifications ) {
				return $this->failure();
			}
			return get_current_user_id() === $actor_id ? array(
				'table'         => $table,
				'grants'        => $grants,
				'notifications' => $notifications,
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
	 * Admit checked engines, exact keys and a fresh private native session fence.
	 *
	 * @param wpdb   $owner Captured database.
	 * @param string $table Selected entity table.
	 * @param string $grants Shared-access table.
	 * @param string $notifications Outbox table.
	 * @return SharingContext|WP_Error
	 */
	private function admit( wpdb $owner, string $table, string $grants, string $notifications ): array|WP_Error {
		$autocommit = $this->db( $owner, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== $this->state( $owner ) ) {
			return $this->failure();
		}
		foreach ( array( $table, $grants, $notifications ) as $name ) {
			$sql = $this->db( $owner, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $name ) );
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
			$index = $this->index( $owner, $name, 'PRIMARY', array( 'id' ) );
			if ( is_wp_error( $index ) ) {
				return $index;
			}
		}
		$index = $this->index( $owner, $grants, 'entity_user', array( 'entity_type', 'entity_id', 'user_id' ) );
		if ( is_wp_error( $index ) ) {
			return $index;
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
		$sql = $this->db( $owner, 'prepare', array( 'SET @free_library_sharing_owner = %s', $token ) );
		if ( ! is_string( $sql ) || '' === $sql || ! in_array( $this->db( $owner, 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return $this->failure();
		}
		$context    = array(
			'db'            => $owner,
			'table'         => $table,
			'grants'        => $grants,
			'notifications' => $notifications,
			'connection'    => $connection,
			'token'         => $token,
		);
		$autocommit = $this->db( $owner, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		return in_array( $autocommit, array( 1, '1' ), true ) && false === $this->state( $owner ) && $this->session( $context ) ? $context : $this->failure();
	}

	/**
	 * Distinguish malformed native metadata from a clean incompatible exact index.
	 *
	 * @param wpdb   $owner Captured database.
	 * @param string $table Fixed table.
	 * @param string $name Required index.
	 * @param array  $columns Ordered required columns.
	 * @phpstan-param list<string> $columns
	 * @return true|WP_Error
	 */
	private function index( wpdb $owner, string $table, string $name, array $columns ): true|WP_Error {
		$sql = $this->db( $owner, 'prepare', array( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $name ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $owner, 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return $this->failure();
		}
		foreach ( $rows as $row ) {
			if ( ! $this->native_row( $row ) || ! is_string( $row['Key_name'] ?? null ) || ! is_string( $row['Column_name'] ?? null ) || false === $this->integer( $row['Non_unique'] ?? null, false ) || false === $this->integer( $row['Seq_in_index'] ?? null ) || ! array_key_exists( 'Sub_part', $row ) || ( null !== $row['Sub_part'] && false === $this->integer( $row['Sub_part'] ) ) ) {
				return $this->failure();
			}
		}
		if ( count( $rows ) !== count( $columns ) ) {
			return $this->storage();
		}
		foreach ( $columns as $position => $column ) {
			$row = $rows[ $position ];
			if ( $name !== $row['Key_name'] || $column !== $row['Column_name'] || 0 !== $this->integer( $row['Non_unique'], false ) || $position + 1 !== $this->integer( $row['Seq_in_index'] ) || null !== $row['Sub_part'] ) {
				return $this->storage();
			}
		}
		return true;
	}

	/**
	 * Preserve a full native selected row while checking consumed policy fields.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param int   $id Exact entity.
	 * @return array<string,scalar|null>|WP_Error
	 */
	private function record( array $context, int $id ): array|WP_Error {
		$sql = $this->db( $context['db'], 'prepare', array( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $context['table'], $id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return $this->failure();
		}
		if ( array() === $rows ) {
			return 'item' === $this->entity_type ? new WP_Error( 'not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) ) : new WP_Error( 'rest_collection_not_found', __( 'Invalid collection ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$row = $rows[0];
		if ( ! $this->native_row( $row ) || $this->integer( $row['id'] ?? null ) !== $id || false === $this->integer( $row['author_id'] ?? null, false ) || ! is_string( $row['date_modified'] ?? null ) ) {
			return $this->failure();
		}
		if ( 'item' === $this->entity_type ? false === $this->integer( $row['content_revision'] ?? null ) : false === $this->integer( $row['bp_group_id'] ?? null, false ) ) {
			return $this->failure();
		}
		foreach ( array( 'visibility', 'sharing_token' ) as $field ) {
			if ( ! array_key_exists( $field, $row ) || ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) ) {
				return $this->failure();
			}
		}
		return $row;
	}

	/**
	 * Evaluate only the established sharing helpers on the original locked row.
	 *
	 * @param wpdb                      $owner Captured database.
	 * @param array<string,scalar|null> $row Raw locked preimage.
	 * @param int                       $actor_id Explicit current principal.
	 * @param string                    $token_action Original requested token action.
	 * @param array<string,mixed>|null  $context Captured ownership when invoked inside an owned transaction.
	 * @return true|WP_Error
	 */
	private function authorize( wpdb $owner, array $row, int $actor_id, string $token_action = 'none', ?array $context = null ): true|WP_Error {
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
			$allowed = 'item' === $this->entity_type ? free_library_user_can_share_item( (object) $row, $actor_id ) : free_library_user_can_share_collection( (object) $row, $actor_id );
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			if ( true !== $allowed ) {
				return $this->forbidden();
			}
			if ( 'item' === $this->entity_type && in_array( $token_action, array( 'create', 'rotate' ), true ) ) {
				if ( ! $this->same_object( $owner ) || ! $this->clean( $owner ) || ( null !== $context && ( true !== $this->state( $owner ) || ! $this->session( $context ) ) ) ) {
					return $this->failure();
				}
				$issue_allowed = free_library_user_can_issue_item_secret_link( (object) $row, $actor_id );
				if ( get_current_user_id() !== $actor_id ) {
					return $this->forbidden();
				}
				if ( true !== $issue_allowed ) {
					return $this->group_item_link_forbidden();
				}
			}
			return true;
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
	 * @phpstan-param SharingContext $context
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
	 * Select only the requested exact entity/user scope under its row locks.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param int   $id Exact entity.
	 * @param array $intent Exact scope.
	 * @phpstan-param SharingIntent $intent
	 * @return array<int,array<string,scalar|null>>|WP_Error
	 */
	private function grants( array $context, int $id, array $intent ): array|WP_Error {
		$users = 'share' === $intent['scope'] ? $intent['user_ids'] : ( 'user' === $intent['scope'] ? array( $intent['user_id'] ) : null );
		if ( array() === $users ) {
			return array();
		}
		$clause = null === $users ? '' : ' AND user_id IN (' . implode( ', ', array_fill( 0, count( $users ), '%d' ) ) . ')';
		$sql    = $this->db( $context['db'], 'prepare', array_merge( array( 'SELECT * FROM %i WHERE entity_type = %s AND entity_id = %d' . $clause . ' ORDER BY user_id ASC LIMIT 201 FOR UPDATE', $context['grants'], $this->entity_type, $id ), $users ?? array() ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return $this->failure();
		}
		$rows = $this->db( $context['db'], 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return $this->failure();
		}
		if ( count( $rows ) > 200 ) {
			if ( null !== $users ) {
				return $this->failure();
			}
			return 'item' === $this->entity_type ? new WP_Error( 'item_sharing_scope_too_large', __( 'This item has too many invitations for one bulk removal. Remove named invitations instead.', 'free-library' ), array( 'status' => 409 ) ) : new WP_Error( 'collection_sharing_scope_too_large', __( 'This collection has too many invitations for one bulk removal. Remove named invitations instead.', 'free-library' ), array( 'status' => 409 ) );
		}
		$by_user  = array();
		$seen_ids = array();
		foreach ( $rows as $row ) {
			if ( ! $this->native_row( $row ) || ( $row['entity_type'] ?? null ) !== $this->entity_type || $this->integer( $row['entity_id'] ?? null ) !== $id || ! is_string( $row['date_shared'] ?? null ) ) {
				return $this->failure();
			}
			$grant_id = $this->integer( $row['id'] ?? null );
			$user_id  = $this->integer( $row['user_id'] ?? null );
			if ( false === $grant_id || false === $user_id || isset( $seen_ids[ $grant_id ] ) || isset( $by_user[ $user_id ] ) || ( null !== $users && ! in_array( $user_id, $users, true ) ) ) {
				return $this->failure();
			}
			$seen_ids[ $grant_id ] = true;
			$by_user[ $user_id ]   = $row;
		}
		ksort( $by_user, SORT_NUMERIC );
		return $by_user;
	}

	/**
	 * Plan and apply only scoped grants and an explicitly requested private token.
	 *
	 * @param array $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param int   $id Target entity.
	 * @param array $intent Exact intent.
	 * @phpstan-param SharingIntent $intent
	 * @param int   $actor_id Current principal.
	 * @return bool|WP_Error
	 */
	private function mutate_locked( array $context, int $id, array $intent, int $actor_id ): bool|WP_Error {
		$row = $this->record( $context, $id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$requested_token_action = 'share' === $intent['scope'] ? $intent['token_action'] : 'none';
		$allowed               = $this->write_authority( $context, $row, $actor_id, $requested_token_action );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$owned = $this->active( $context, $actor_id );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$before = $this->grants( $context, $id, $intent );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		$expected     = $row;
		$new_grants   = array();
		$token_action = $requested_token_action;
		if ( 'none' !== $token_action && 'private' !== $row['visibility'] ) {
			return 'item' === $this->entity_type ? new WP_Error( 'item_token_requires_private', __( 'Secret links are only available for private items.', 'free-library' ), array( 'status' => 400 ) ) : new WP_Error( 'collection_token_requires_private', __( 'Secret links are only available for private collections.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( 'item' === $this->entity_type ) {
			$has_token = null !== $row['sharing_token'] && '' !== $row['sharing_token'];
			if ( ( 'create' === $token_action && $has_token ) || ( 'revoke' === $token_action && ! $has_token ) ) {
				$token_action = 'none';
			}
			if ( 'none' !== $token_action && PHP_INT_MAX === $this->integer( $row['content_revision'] ) ) {
				return $this->failure();
			}
		}
		$missing = 'share' === $intent['scope'] ? array_values( array_diff( $intent['user_ids'], array_keys( $before ) ) ) : array();
		if ( 'none' !== $token_action || array() !== $missing ) {
			$now = $this->clock( $context['db'], $actor_id );
			if ( is_wp_error( $now ) ) {
				return $now;
			}
			$owned = $this->active( $context, $actor_id );
			if ( is_wp_error( $owned ) ) {
				return $owned;
			}
			foreach ( $missing as $user_id ) {
				$new_grants[ $user_id ] = $now;
			}
			if ( 'none' !== $token_action ) {
				$token = in_array( $token_action, array( 'create', 'rotate' ), true ) ? $this->token( $context['db'], $row['sharing_token'], $actor_id ) : null;
				if ( is_wp_error( $token ) ) {
					return $token;
				}
				$expected['sharing_token'] = $token;
				$expected['date_modified'] = $now;
				if ( 'item' === $this->entity_type ) {
					$expected['content_revision'] = $this->integer( $row['content_revision'] ) + 1;
				}
				$owned = $this->active( $context, $actor_id );
				if ( is_wp_error( $owned ) ) {
					return $owned;
				}
			}
		}
		$allowed = $this->write_authority( $context, $row, $actor_id, $requested_token_action );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( 'item' === $this->entity_type && 'none' !== $token_action ) {
			$written = $this->write_token( $context, $id, $expected, $actor_id, $row, $requested_token_action );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
		}
		if ( 'share' === $intent['scope'] ) {
			foreach ( $new_grants as $user_id => $date ) {
				$written = $this->insert_grant( $context, $id, $user_id, $date, $actor_id, $row, $requested_token_action );
				if ( is_wp_error( $written ) ) {
					return $written;
				}
			}
		} else {
			foreach ( $before as $grant ) {
				$written = $this->delete_grant( $context, $grant, $actor_id, $row, $requested_token_action );
				if ( is_wp_error( $written ) ) {
					return $written;
				}
			}
		}
		if ( 'collection' === $this->entity_type && 'none' !== $token_action ) {
			$written = $this->write_token( $context, $id, $expected, $actor_id, $row, $requested_token_action );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
		}
		$actual = array();
		$proof  = $this->postimage( $context, $id, $intent, $expected, $before, $new_grants, $actual );
		if ( is_wp_error( $proof ) ) {
			return $proof;
		}
		foreach ( $this->notify ? $new_grants : array() as $user_id => $date ) {
			if ( $user_id === $actor_id ) {
				continue;
			}
			$owned = $this->write_authority( $context, $row, $actor_id, $requested_token_action );
			if ( is_wp_error( $owned ) ) {
				return $owned;
			}
			$grant_id = $this->integer( $actual[ $user_id ]['id'] ?? null );
			if ( false === $grant_id || ! Free_Library_Share_Notification_Store::enqueue( $context['db'], $context['notifications'], $grant_id, $actor_id, gmdate( 'Y-m-d H:i:s' ), $context['connection'], $context['token'] ) ) {
				return $this->failure();
			}
			$owned = $this->active( $context, $actor_id );
			if ( is_wp_error( $owned ) ) {
				return $owned;
			}
			$this->notification_added = true;
		}
		$allowed = $this->write_authority( $context, $row, $actor_id, $requested_token_action );
		return is_wp_error( $allowed ) ? $allowed : 'none' !== $token_action;
	}

	/**
	 * Reprove original-row sharing authority immediately before each actual write.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param array<string,scalar|null> $original Locked entity preimage.
	 * @param int                       $actor_id Current principal.
	 * @return true|WP_Error
	 */
	private function write_authority( array $context, array $original, int $actor_id, string $token_action = 'none' ): true|WP_Error {
		$allowed = $this->authorize( $context['db'], $original, $actor_id, $token_action, $context );
		return is_wp_error( $allowed ) ? $allowed : $this->active( $context, $actor_id );
	}

	/**
	 * Insert one missing target invitation with both native session predicates.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param int                       $id Entity.
	 * @param int                       $user_id Selected recipient.
	 * @param string                    $date Checked native clock.
	 * @param int                       $actor_id Current principal.
	 * @param array<string,scalar|null> $original Original locked entity.
	 * @param string                    $token_action Original requested token action.
	 * @return true|WP_Error
	 */
	private function insert_grant( array $context, int $id, int $user_id, string $date, int $actor_id, array $original, string $token_action = 'none' ): true|WP_Error {
		$owned = $this->write_authority( $context, $original, $actor_id, $token_action );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'INSERT INTO %i (entity_type, entity_id, user_id, date_shared) SELECT %s, %d, %d, %s WHERE CONNECTION_ID() = %d AND @free_library_sharing_owner = %s', $context['grants'], $this->entity_type, $id, $user_id, $date, $context['connection'], $context['token'] ) );
		if ( ! is_string( $sql ) || '' === $sql || 1 !== $this->db( $context['db'], 'query', array( $sql ) ) ) {
			return $this->failure();
		}
		return $this->active( $context, $actor_id );
	}

	/**
	 * Delete only one captured exact grant identity and tuple under both fences.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param array<string,scalar|null> $row Captured grant.
	 * @param int                       $actor_id Current principal.
	 * @param array<string,scalar|null> $original Original locked entity.
	 * @param string                    $token_action Original requested token action.
	 * @return true|WP_Error
	 */
	private function delete_grant( array $context, array $row, int $actor_id, array $original, string $token_action = 'none' ): true|WP_Error {
		$owned = $this->write_authority( $context, $original, $actor_id, $token_action );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		$sql = $this->db( $context['db'], 'prepare', array( 'DELETE FROM %i WHERE id = %d AND entity_type = %s AND entity_id = %d AND user_id = %d AND CONNECTION_ID() = %d AND @free_library_sharing_owner = %s', $context['grants'], $this->integer( $row['id'] ), $this->entity_type, $this->integer( $row['entity_id'] ), $this->integer( $row['user_id'] ), $context['connection'], $context['token'] ) );
		if ( ! is_string( $sql ) || '' === $sql || 1 !== $this->db( $context['db'], 'query', array( $sql ) ) ) {
			return $this->failure();
		}
		return $this->active( $context, $actor_id );
	}

	/**
	 * Update only secret-link state and its normal modification timestamp.
	 *
	 * @param array                     $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param int                       $id Entity.
	 * @param array<string,scalar|null> $expected Planned full row.
	 * @param int                       $actor_id Current principal.
	 * @param array<string,scalar|null> $original Original locked entity.
	 * @param string                    $token_action Original requested token action.
	 * @return true|WP_Error
	 */
	private function write_token( array $context, int $id, array $expected, int $actor_id, array $original, string $token_action = 'none' ): true|WP_Error {
		$owned = $this->write_authority( $context, $original, $actor_id, $token_action );
		if ( is_wp_error( $owned ) ) {
			return $owned;
		}
		if ( 'item' === $this->entity_type ) {
			$placeholder = null === $expected['sharing_token'] ? 'NULL' : '%s';
			$values      = array( $context['table'] );
			if ( null !== $expected['sharing_token'] ) {
				$values[] = $expected['sharing_token'];
			}
			$values = array_merge( $values, array( $expected['date_modified'], $expected['content_revision'], $id, $this->integer( $original['content_revision'] ), $context['connection'], $context['token'] ) );
			$sql    = $this->db( $context['db'], 'prepare', array_merge( array( 'UPDATE %i SET sharing_token = ' . $placeholder . ', date_modified = %s, content_revision = %d WHERE id = %d AND content_revision = %d AND CONNECTION_ID() = %d AND @free_library_sharing_owner = %s' ), $values ) );
			if ( ! is_string( $sql ) || '' === $sql || 1 !== $this->db( $context['db'], 'query', array( $sql ) ) ) {
				return $this->failure();
			}
			return $this->active( $context, $actor_id );
		}
		$placeholder = null === $expected['sharing_token'] ? 'NULL' : '%s';
		$values      = array( $context['table'] );
		if ( null !== $expected['sharing_token'] ) {
			$values[] = $expected['sharing_token'];
		}
		$values = array_merge( $values, array( $expected['date_modified'], $id, $context['connection'], $context['token'] ) );
		$sql    = $this->db( $context['db'], 'prepare', array_merge( array( 'UPDATE %i SET sharing_token = ' . $placeholder . ', date_modified = %s WHERE id = %d AND CONNECTION_ID() = %d AND @free_library_sharing_owner = %s' ), $values ) );
		if ( ! is_string( $sql ) || '' === $sql || ! in_array( $this->db( $context['db'], 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return $this->failure();
		}
		return $this->active( $context, $actor_id );
	}

	/**
	 * Prove the exact entity and scoped grant postimages before completion.
	 *
	 * @param array                                $context Captured ownership.
	 * @phpstan-param SharingContext $context
	 * @param int                                  $id Entity.
	 * @param array                                $intent Exact scope.
	 * @phpstan-param SharingIntent $intent
	 * @param array<string,scalar|null>            $expected Full expected entity.
	 * @param array<int,array<string,scalar|null>> $before Captured existing grants.
	 * @param array<int,string>                    $new_grants Newly granted users and dates.
	 * @param array<int,array<string,scalar|null>> $actual Verified actual grant postimage.
	 * @return true|WP_Error
	 */
	private function postimage( array $context, int $id, array $intent, array $expected, array $before, array $new_grants, array &$actual ): true|WP_Error {
		$row    = $this->record( $context, $id );
		$fields = 'item' === $this->entity_type ? array( 'id', 'author_id', 'content_revision' ) : array( 'id', 'author_id', 'bp_group_id' );
		if ( is_wp_error( $row ) || $this->normalized( $row, $fields ) !== $this->normalized( $expected, $fields ) ) {
			return $this->failure();
		}
		$after = $this->grants( $context, $id, $intent );
		if ( is_wp_error( $after ) ) {
			return $this->failure();
		}
		if ( 'share' !== $intent['scope'] ) {
			return array() === $after ? true : $this->failure();
		}
		if ( array_keys( $after ) !== $intent['user_ids'] ) {
			return $this->failure();
		}
		$actual = $after;
		foreach ( $after as $user_id => $grant ) {
			if ( isset( $before[ $user_id ] ) ) {
				if ( $this->normalized( $grant, array( 'id', 'entity_id', 'user_id' ) ) !== $this->normalized( $before[ $user_id ], array( 'id', 'entity_id', 'user_id' ) ) ) {
					return $this->failure();
				}
			} elseif ( ! isset( $new_grants[ $user_id ] ) || $grant['date_shared'] !== $new_grants[ $user_id ] ) {
				return $this->failure();
			}
		}
		return true;
	}

	/**
	 * Normalize only already-validated known stored integer columns for comparison.
	 *
	 * @param array<string,scalar|null> $row Captured native row.
	 * @param array                     $fields Validated integer columns.
	 * @phpstan-param list<string> $fields
	 * @return array<string,scalar|null>
	 */
	private function normalized( array $row, array $fields ): array {
		foreach ( $fields as $field ) {
			$row[ $field ] = $this->integer( $row[ $field ], 'author_id' !== $field && 'bp_group_id' !== $field );
		}
		return $row;
	}

	/**
	 * Read one native nonempty clock value with contained callback diagnostics.
	 *
	 * @param wpdb $owner Captured database.
	 * @param int  $actor_id Current principal.
	 * @return non-empty-string|WP_Error
	 */
	private function clock( wpdb $owner, int $actor_id ): string|WP_Error {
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
			$value = current_time( 'mysql' );
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			return $this->valid_clock( $value ) ? $value : $this->failure();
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
	 * Generate only an explicitly requested fresh private link secret.
	 *
	 * @param wpdb        $owner Captured database.
	 * @param scalar|null $old Old token, validated as string or null by the locked read.
	 * @param int         $actor_id Current principal.
	 * @return string|WP_Error
	 */
	private function token( wpdb $owner, mixed $old, int $actor_id ): string|WP_Error {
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
			$value = Free_Library_Sharing_Token::generate();
			if ( get_current_user_id() !== $actor_id ) {
				return $this->forbidden();
			}
			return $this->valid_token( $value, $old ) ? $value : $this->failure();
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
	 * Check an actual clock result independently of declared core return types.
	 *
	 * @param mixed $value Native filtered value.
	 * @return bool
	 * @phpstan-assert-if-true non-empty-string $value
	 */
	private function valid_clock( mixed $value ): bool {
		return is_string( $value ) && '' !== $value;
	}

	/**
	 * Check a generated token without retaining a reused secret.
	 *
	 * @param mixed $value Generated value.
	 * @param mixed $old Validated old token.
	 * @return bool
	 */
	private function valid_token( mixed $value, mixed $old ): bool {
		return is_string( $value ) && 32 === strlen( $value ) && $value !== $old;
	}

	/**
	 * Return only the neutral update failure and optional completion evidence.
	 *
	 * @param string|null $outcome Available completion evidence.
	 * @return WP_Error
	 */
	private function failure( ?string $outcome = null ): WP_Error {
		$data = array( 'status' => 500 );
		if ( null !== $outcome ) {
			$data['transaction_outcome'] = $outcome;
		}
		return new WP_Error( 'db_error', ( 'item' === $this->entity_type ? __( 'The item sharing could not be updated.', 'free-library' ) : __( 'The collection could not be updated.', 'free-library' ) ), $data );
	}

	/**
	 * Return the finite incompatible-storage result.
	 *
	 * @return WP_Error
	 */
	private function storage(): WP_Error {
		return 'item' === $this->entity_type ? new WP_Error( 'item_storage_unavailable', __( 'The item sharing storage is not ready.', 'free-library' ), array( 'status' => 503 ) ) : new WP_Error( 'collection_storage_unavailable', __( 'The collection storage is not ready.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Return the established sharing authority denial.
	 *
	 * @return WP_Error
	 */
	private function forbidden(): WP_Error {
		return new WP_Error( 'forbidden', ( 'item' === $this->entity_type ? __( 'You do not have permission to share this item.', 'free-library' ) : __( 'You do not have permission to share this collection.', 'free-library' ) ), array( 'status' => 403 ) );
	}

	/**
	 * Return the finite group-item secret-link issuance refusal.
	 *
	 * @return WP_Error
	 */
	private function group_item_link_forbidden(): WP_Error {
		return new WP_Error(
			'free_library_group_item_link_forbidden',
			__( 'Only editors can create a secret link for an item in a group collection.', 'free-library' ),
			array( 'status' => 403 )
		);
	}
}

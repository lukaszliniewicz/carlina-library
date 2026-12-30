<?php
/**
 * Library comments REST operations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-share-link-token.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Comment_Events_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-comment-events-adapter.php';
}

if ( ! class_exists( 'Free_Library_Comment_Read_Service', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-comment-read-service.php';
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Input', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-input.php';
}

if ( ! class_exists( 'Free_Library_Comment_Policy', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-comment-policy.php';
}

/**
 * Own the Library comments REST boundary.
 */
class Free_Library_REST_Comments_Controller {
	/**
	 * REST namespace supplied by the shared controller.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Resource route prefix.
	 *
	 * @var string
	 */
	protected $rest_base = 'comments';

	/**
	 * Maximum stored content in bytes, matching the comments.content TEXT column.
	 */
	private const MAX_CONTENT_BYTES = 65535;

	/**
	 * Bind the shared REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register routes and their existing admission callbacks.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_comments' ),
					'permission_callback' => array( $this, 'check_list_permission' ),
					'args'                => array(
						'item_id' => array(
							'validate_callback' => function ( $param ) {
								return is_numeric( $param ); },
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_comment' ),
					'permission_callback' => array( $this, 'check_item_comment_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_comment' ),
					'permission_callback' => array( $this, 'check_comment_permissions' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the comment.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_comment' ),
					'permission_callback' => array( $this, 'check_comment_permissions' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the comment.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/approve',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'approve_comment' ),
					'permission_callback' => array( $this, 'check_approval_permission' ),
					'args'                => array(
						'version' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * The queue is for moderators; an item's thread follows the item.
	 *
	 * @param WP_REST_Request $request Request credentials and list choice.
	 * @return true|WP_Error
	 */
	public function check_list_permission( $request ) {
		if ( $this->asks_for_queue( $request ) ) {
			if ( ! is_user_logged_in() ) {
				return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
			}
			return free_library_is_editor_or_admin()
				? true
				: new WP_Error( 'rest_forbidden', __( 'You are not allowed to moderate comments.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( ! isset( $request['item_id'] ) ) {
			return new WP_Error( 'rest_missing_callback_param', __( 'Please fill in all required fields.', 'free-library' ), array( 'status' => 400 ) );
		}
		return $this->check_item_read_permission( $request );
	}

	/**
	 * Whether the list request is for everything that waits.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function asks_for_queue( $request ) {
		return ! isset( $request['item_id'] ) && 'pending' === ( $request['status'] ?? null );
	}

	/**
	 * Comments that wait for approval, oldest first, on items the moderator may read.
	 *
	 * @param WP_REST_Request $request Page choice.
	 * @return WP_REST_Response|WP_Error
	 */
	private function get_queue( $request ) {
		global $wpdb;
		$page     = max( 1, (int) ( $request['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $request['per_page'] ?? 20 ) ) );
		$table    = Free_Library_Database::instance()->get_table_name( 'comments' );
		$rows     = $this->checked_comment_db(
			'get_results',
			array(
				$wpdb->prepare(
					"SELECT id, item_id FROM %i WHERE status IN ('pending','pending_again') ORDER BY date_created ASC, id ASC",
					$table
				),
				ARRAY_A,
			)
		);
		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'db_error', __( 'Could not load the comments.', 'free-library' ), array( 'status' => 500 ) );
		}
		$items = array();
		$open  = array();
		foreach ( $rows as $row ) {
			$item_id = (int) $row['item_id'];
			if ( ! array_key_exists( $item_id, $items ) ) {
				$item = $this->get_item_by_id( $item_id );
				if ( is_wp_error( $item ) ) {
					return $item;
				}
				$items[ $item_id ] = $item && true === $this->check_current_item_access_permission( $item, $request ) ? $item : null;
			}
			if ( null !== $items[ $item_id ] ) {
				$open[] = (int) $row['id'];
			}
		}
		$chosen = array_slice( $open, ( $page - 1 ) * $per_page, $per_page );
		$rows   = $chosen ? $this->checked_comment_db(
			'get_results',
			array(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE status IN ('pending','pending_again') AND id IN (" . implode( ',', array_fill( 0, count( $chosen ), '%d' ) ) . ') ORDER BY date_created ASC, id ASC',
					array_merge( array( $table ), $chosen )
				),
				ARRAY_A,
			)
		) : array();
		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'db_error', __( 'Could not load the comments.', 'free-library' ), array( 'status' => 500 ) );
		}
		$comments = array();
		foreach ( $rows as $row ) {
			$item       = $items[ (int) $row['item_id'] ];
			$formatted  = Free_Library_Comment_Read_Service::format_one( $row );
			$comments[] = array(
				'id'             => (int) $row['id'],
				'item_id'        => (int) $row['item_id'],
				'item_title'     => (string) ( $item->title ?? '' ),
				'item_slug'      => (string) ( $item->slug ?? '' ),
				'user_id'        => (int) $row['user_id'],
				'author_name'    => $formatted['author_name'],
				'content'        => $formatted['content'],
				'type'           => (string) $row['type'],
				'rating'         => (int) $row['rating'],
				'parent_id'      => (int) $row['parent_id'],
				'date_created'   => $row['date_created'],
				'date_formatted' => $formatted['date_formatted'],
				'changed'        => Free_Library_Comment_Policy::PENDING_AGAIN === $row['status'],
				'version'        => Free_Library_Comment_Policy::version( $row ),
			);
		}
		$response = new WP_REST_Response(
			array(
				'comments' => $comments,
				'total'    => count( $open ),
				'page'     => $page,
				'per_page' => $per_page,
			),
			200
		);
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Require a moderator who may read the comment's item.
	 *
	 * @param WP_REST_Request $request Request credentials and comment identity.
	 * @return true|WP_Error
	 */
	public function check_approval_permission( $request ) {
		$permission = $this->check_comment_permissions( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return free_library_is_editor_or_admin() ? true : $this->comment_not_found();
	}

	/**
	 * Approve a waiting comment as it was read in the queue. Its notices go out here if it has never been approved before.
	 *
	 * @param WP_REST_Request $request Request credentials, comment identity and the version that was read.
	 * @return WP_REST_Response|WP_Error
	 */
	public function approve_comment( $request ) {
		global $wpdb;
		$permission = $this->check_approval_permission( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$comment_id = (int) $request['id'];
		$expected   = $this->read_comment_for_mutation( $comment_id );
		if ( is_wp_error( $expected ) ) {
			return $expected;
		}
		$started = $this->begin_comment_transaction();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		try {
			$current = $this->lock_mutation_root( $comment_id, (int) $expected->item_id, $request );
			if ( is_wp_error( $current ) ) {
				return $this->abort_comment_transaction( $current );
			}
			$status = (string) $current->status;
			if ( Free_Library_Comment_Policy::APPROVED !== $status ) {
				if ( ! Free_Library_Comment_Policy::waits( $status ) ) {
					return $this->abort_comment_transaction( $this->comment_not_found() );
				}
				if ( Free_Library_Comment_Policy::version( $current ) !== ( $request['version'] ?? null ) ) {
					return $this->abort_comment_transaction( new WP_Error( 'comment_changed', __( 'The comment has changed in the meantime. Read it again before you approve it.', 'free-library' ), array( 'status' => 409 ) ) );
				}
				$data           = get_object_vars( $current );
				$data['status'] = Free_Library_Comment_Policy::APPROVED;
				$result         = $this->checked_comment_db(
					'update',
					array(
						Free_Library_Database::instance()->get_table_name( 'comments' ),
						array( 'status' => $data['status'] ),
						array(
							'id'      => $comment_id,
							'item_id' => (int) $current->item_id,
						),
						array( '%s' ),
						array( '%d', '%d' ),
					)
				);
				if ( 1 !== $result || ! $this->comment_tuple_matches( $this->locked_comment( $comment_id ), $comment_id, $data ) ) {
					return $this->abort_comment_transaction( $this->comment_db_error() );
				}
			}
			$committed = $this->commit_comment_transaction();
			if ( is_wp_error( $committed ) ) {
				return $committed;
			}
		} catch ( Throwable $error ) {
			return $this->abort_comment_transaction( $this->comment_db_error() );
		}
		if ( Free_Library_Comment_Policy::PENDING === $status ) {
			$this->announce_comment( $comment_id );
		}
		return new WP_REST_Response(
			array(
				'id'     => $comment_id,
				'status' => Free_Library_Comment_Policy::APPROVED,
			),
			200
		);
	}

	/**
	 * Send the notices of a comment that others can now see.
	 *
	 * @param int $comment_id Committed comment identity.
	 * @return void
	 */
	private function announce_comment( $comment_id ) {
		if ( function_exists( 'bp_activity_add' ) && function_exists( 'bp_core_get_userlink' ) ) {
			$this->add_buddypress_activity_for_comment( $comment_id );
		}

		// The adapter notifies through BuddyPress when it is present, else by email.
		$this->notify_comment_owner( $comment_id );
	}

	/**
	 * Read the authorized formatted comment tree.
	 *
	 * @param WP_REST_Request $request Request credentials and item identity.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_comments( $request ) {
		$permission = $this->check_list_permission( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( $this->asks_for_queue( $request ) ) {
			return $this->get_queue( $request );
		}

		$item_id = (int) $request['item_id'];

		$comments = Free_Library_Comment_Read_Service::read( $item_id );
		if ( is_wp_error( $comments ) ) {
			return $comments;
		}

		$response = new WP_REST_Response( $comments, 200 );
		if ( $this->holds_waiting( $comments ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * Whether a thread shows anything that waits, which only this viewer may get.
	 *
	 * @param array<int|string,mixed> $comments Formatted tree.
	 * @return bool
	 */
	private function holds_waiting( array $comments ) {
		foreach ( $comments as $comment ) {
			if ( is_array( $comment ) && ( Free_Library_Comment_Policy::PENDING === ( $comment['status'] ?? '' ) || $this->holds_waiting( (array) ( $comment['children'] ?? array() ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Create an authorized comment in an owned transaction.
	 *
	 * @param WP_REST_Request $request Request credentials and mutation input.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_comment( $request ) {
		$permission = $this->check_item_comment_permission( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		global $wpdb;
		$params = $request->get_params();

		$item_id   = isset( $params['item_id'] ) ? intval( $params['item_id'] ) : 0;
		$content   = isset( $params['content'] ) ? wp_kses_post( $params['content'] ) : '';
		$type      = isset( $params['type'] ) && in_array( $params['type'], array( 'comment', 'review' ), true ) ? $params['type'] : 'comment';
		$rating    = isset( $params['rating'] ) ? intval( $params['rating'] ) : 0;
		$parent_id = $params['parent_id'] ?? 0;

		if ( empty( $item_id ) || empty( $content ) ) {
			return new WP_Error( 'bad_request', __( 'Please fill in all required fields.', 'free-library' ), array( 'status' => 400 ) );
		}

		$length = $this->check_comment_content_length( $content );
		if ( is_wp_error( $length ) ) {
			return $length;
		}

		if ( 'review' === $type && ( $rating < 1 || $rating > 5 ) ) {
			return new WP_Error( 'bad_request', __( 'Please provide a valid rating.', 'free-library' ), array( 'status' => 400 ) );
		}

		if ( ! $this->canonical_comment_integer( $parent_id ) ) {
			return new WP_Error( 'invalid_comment_parent', __( 'The parent comment does not belong to this item.', 'free-library' ), array( 'status' => 400 ) );
		}
		$parent_id = (int) $parent_id;
		$status    = Free_Library_Comment_Policy::new_status( free_library_is_editor_or_admin() );
		if ( is_wp_error( $status ) ) {
			return $status;
		}
		$started = $this->begin_comment_transaction();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		try {
			$item = $this->lock_comment_item( $item_id, $request );
			if ( is_wp_error( $item ) ) {
				return $this->abort_comment_transaction( $item );
			}
			$seen      = array();
			$cursor_id = $parent_id;
			for ( $depth = 0; $cursor_id > 0; ++$depth ) {
				if ( isset( $seen[ $cursor_id ] ) ) {
					return $this->abort_comment_transaction( new WP_Error( 'invalid_comment_parent', __( 'The comment thread is circular.', 'free-library' ), array( 'status' => 409 ) ) );
				}
				if ( $depth >= 50 ) {
					return $this->abort_comment_transaction( new WP_Error( 'comment_depth_limit', __( 'The comment thread is too deep.', 'free-library' ), array( 'status' => 409 ) ) );
				}
				$seen[ $cursor_id ] = true;
				$parent             = $this->locked_comment( $cursor_id );
				if ( is_wp_error( $parent ) ) {
					return $this->abort_comment_transaction( $parent );
				}
				if ( ! $this->valid_comment_row( $parent, $cursor_id ) || $item_id !== (int) $parent->item_id || 'approved' !== $parent->status ) {
					return $this->abort_comment_transaction( new WP_Error( 'invalid_comment_parent', __( 'The parent comment does not belong to this item.', 'free-library' ), array( 'status' => 0 === $depth ? 400 : 409 ) ) );
				}
				$cursor_id = (int) $parent->parent_id;
			}
			$data   = array(
				'item_id'      => $item_id,
				'user_id'      => get_current_user_id(),
				'content'      => $content,
				'type'         => $type,
				'rating'       => 'review' === $type ? $rating : 0,
				'parent_id'    => $parent_id,
				'status'       => $status,
				'date_created' => current_time( 'mysql' ),
			);
			$result = $this->checked_comment_db( 'insert', array( Free_Library_Database::instance()->get_table_name( 'comments' ), $data ) );
			if ( 1 !== $result || ! $this->canonical_comment_integer( $wpdb->insert_id, true ) ) {
				return $this->abort_comment_transaction( $this->comment_db_error() );
			}
			$new_comment_id = (int) $wpdb->insert_id;
			$saved          = $this->locked_comment( $new_comment_id );
			if ( ! $this->comment_tuple_matches( $saved, $new_comment_id, $data ) ) {
				return $this->abort_comment_transaction( $this->comment_db_error() );
			}
			$committed = $this->commit_comment_transaction();
			if ( is_wp_error( $committed ) ) {
				return $committed;
			}
		} catch ( Throwable $error ) {
			return $this->abort_comment_transaction( $this->comment_db_error() );
		}

		if ( Free_Library_Comment_Policy::APPROVED === $status ) {
			$this->announce_comment( $new_comment_id );
		}

		$comment = $this->get_saved_comment_data( $new_comment_id );
		if ( is_wp_error( $comment ) ) {
			return $comment;
		}
		if ( null === $comment ) {
			return new WP_Error(
				'db_error',
				__( 'Could not load the saved comment.', 'free-library' ),
				array(
					'status'        => 500,
					'comment_saved' => true,
					'comment_id'    => $new_comment_id,
				)
			);
		}

		return new WP_REST_Response( $comment, 201 );
	}

	/**
	 * Update content under current item and owner authority.
	 *
	 * @param WP_REST_Request $request Request credentials and mutation input.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_comment( $request ) {
		$permission = $this->check_comment_permissions( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		global $wpdb;
		$comment_id = (int) $request['id'];
		$params     = $request->get_params();
		$content    = isset( $params['content'] ) ? wp_kses_post( $params['content'] ) : '';

		if ( empty( $content ) ) {
			return new WP_Error( 'bad_request', __( 'Invalid data provided.', 'free-library' ), array( 'status' => 400 ) );
		}

		$length = $this->check_comment_content_length( $content );
		if ( is_wp_error( $length ) ) {
			return $length;
		}

		$expected = $this->read_comment_for_mutation( $comment_id );
		if ( is_wp_error( $expected ) ) {
			return $expected;
		}
		$started = $this->begin_comment_transaction();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		try {
			$current = $this->lock_mutation_root( $comment_id, (int) $expected->item_id, $request );
			if ( is_wp_error( $current ) ) {
				return $this->abort_comment_transaction( $current );
			}
			if ( in_array( (string) $current->status, array( 'removed', 'erased' ), true ) ) {
				return $this->abort_comment_transaction( $this->comment_not_found() );
			}
			$status = Free_Library_Comment_Policy::changed_status( (string) $current->status, free_library_is_editor_or_admin() );
			if ( is_wp_error( $status ) ) {
				return $this->abort_comment_transaction( $status );
			}
			$data            = get_object_vars( $current );
			$data['content'] = $content;
			$data['status']  = $status;
			$result          = $this->checked_comment_db(
				'update',
				array(
					Free_Library_Database::instance()->get_table_name( 'comments' ),
					array(
						'content' => $content,
						'status'  => $status,
					),
					array(
						'id'      => $comment_id,
						'item_id' => (int) $current->item_id,
					),
					array( '%s', '%s' ),
					array( '%d', '%d' ),
				)
			);
			if ( ! in_array( $result, array( 0, 1 ), true ) || ! $this->comment_tuple_matches( $this->locked_comment( $comment_id ), $comment_id, $data ) ) {
				return $this->abort_comment_transaction( $this->comment_db_error() );
			}
			$committed = $this->commit_comment_transaction();
			if ( is_wp_error( $committed ) ) {
				return $committed;
			}
		} catch ( Throwable $error ) {
			return $this->abort_comment_transaction( $this->comment_db_error() );
		}

		$comment = $this->get_saved_comment_data( $comment_id );
		if ( is_wp_error( $comment ) ) {
			return $comment;
		}
		if ( null === $comment ) {
			return new WP_Error(
				'not_found',
				__( 'Comment not found.', 'free-library' ),
				array(
					'status'        => 404,
					'comment_saved' => true,
					'comment_id'    => $comment_id,
				)
			);
		}
		$comment['message'] = __( 'Comment updated successfully.', 'free-library' );
		return new WP_REST_Response( $comment, 200 );
	}

	/**
	 * Delete a reply-less comment, or replace a commented thread root with a
	 * removed placeholder so its replies stay, before shared activity cleanup.
	 *
	 * @param WP_REST_Request $request Request credentials and mutation input.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_comment( $request ) {
		global $wpdb;
		$permission = $this->check_comment_permissions( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$comment_id   = (int) $request['id'];
		$comment_data = Free_Library_Comment_Read_Service::read_one( $comment_id );
		if ( is_wp_error( $comment_data ) ) {
			return $comment_data;
		}
		if ( null === $comment_data ) {
			return new WP_Error( 'not_found', __( 'Comment not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		if ( ! $this->canonical_comment_integer( $comment_data['item_id'] ?? null, true ) ) {
			return $this->comment_not_found();
		}
		$item_id      = (int) $comment_data['item_id'];
		$response_row = $comment_data;
		$started      = $this->begin_comment_transaction();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		try {
			$current = $this->lock_mutation_root( $comment_id, $item_id, $request );
			if ( is_wp_error( $current ) ) {
				return $this->abort_comment_transaction( $current );
			}
			$children = $this->locked_comment_children( $comment_id );
			if ( is_wp_error( $children ) ) {
				return $this->abort_comment_transaction( $children );
			}
			if ( array() === $children ) {
				$deleted = $this->delete_locked_comment( $comment_id, $item_id );
				if ( is_wp_error( $deleted ) ) {
					return $this->abort_comment_transaction( $deleted );
				}
			} else {
				$placeholder  = array(
					'content' => '',
					'user_id' => 0,
					'rating'  => 0,
					'status'  => 'removed',
				);
				$updated      = $this->checked_comment_db(
					'update',
					array(
						Free_Library_Database::instance()->get_table_name( 'comments' ),
						$placeholder,
						array(
							'id'      => $comment_id,
							'item_id' => $item_id,
						),
						array( '%s', '%d', '%d', '%s' ),
						array( '%d', '%d' ),
					)
				);
				$saved        = $this->locked_comment( $comment_id );
				if ( 1 !== $updated || ! $this->valid_comment_row( $saved, $comment_id )
					|| '' !== $saved->content || 0 !== (int) $saved->user_id || 0 !== (int) $saved->rating || 'removed' !== $saved->status ) {
					return $this->abort_comment_transaction( $this->comment_db_error() );
				}
				$response_row = array_merge( (array) $current, $placeholder );
			}
			$committed = $this->commit_comment_transaction();
			if ( is_wp_error( $committed ) ) {
				return $committed;
			}
		} catch ( Throwable $error ) {
			return $this->abort_comment_transaction( $this->comment_db_error() );
		}
		$failed_activity_ids = array();
		if (
			true !== Free_Library_Comment_Events_Adapter::remove_deleted_comment_activity(
				array(
					'component'         => FREE_LIBRARY_PREFIX,
					'secondary_item_id' => $comment_id,
				)
			)
		) {
			$failed_activity_ids[] = $comment_id;
		}
		if ( ! empty( $failed_activity_ids ) ) {
			return new WP_Error(
				'comment_activity_cleanup_failed',
				__( 'Comments were deleted, but public activity removal could not be verified.', 'free-library' ),
				array(
					'status'               => 500,
					'comment_id'           => $comment_id,
					'comments_deleted'     => true,
					'activity_comment_ids' => $failed_activity_ids,
				)
			);
		}

		try {
			$comment_response = Free_Library_Comment_Read_Service::format_one( $response_row );
		} catch ( Throwable $projection_failure ) {
			$comment_response = null;
		}
		if ( ! is_array( $comment_response ) ) {
			return new WP_Error(
				'comment_response_unavailable',
				__( 'Comments were deleted, but the response could not be prepared.', 'free-library' ),
				array(
					'status'           => 500,
					'comments_deleted' => true,
					'comment_id'       => $comment_id,
				)
			);
		}
		$comment_response['message'] = __( 'Comment deleted successfully.', 'free-library' );
		return new WP_REST_Response( $comment_response, 200 );
	}

	/**
	 * Contain a single database call and its diagnostics without leaking them.
	 *
	 * @param string            $method Database method.
	 * @param array<int, mixed> $arguments Database arguments.
	 * @return mixed|WP_Error
	 */
	private function checked_comment_db( $method, $arguments ) {
		global $wpdb;
		$previous = null;
		try {
			$previous = $wpdb->suppress_errors( true );
			if ( ! is_bool( $previous ) ) {
				return $this->comment_db_error();
			}
			$wpdb->last_error = '';
			$result           = $wpdb->$method( ...$arguments );
			if ( ! is_string( $wpdb->last_error ) || '' !== $wpdb->last_error ) {
				return $this->comment_db_error();
			}
			return $result;
		} catch ( Throwable $error ) {
			return $this->comment_db_error();
		} finally {
			$wpdb->last_error = '';
			if ( is_bool( $previous ) ) {
				$wpdb->suppress_errors( $previous );
			}
		}
	}

	/**
	 * Reject content the comments.content TEXT column cannot store whole.
	 *
	 * @param string $content Sanitized content.
	 * @return true|WP_Error
	 */
	private function check_comment_content_length( $content ) {
		// The helper proves UTF-8 text; the byte check matches the TEXT column.
		if ( null !== Free_Library_Input::bounded_string( $content, self::MAX_CONTENT_BYTES )
			&& strlen( $content ) <= self::MAX_CONTENT_BYTES ) {
			return true;
		}
		return new WP_Error(
			'comment_content_too_long',
			__( 'Your comment is too long. Please shorten it.', 'free-library' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Finite database failure.
	 *
	 * @return WP_Error
	 */
	private function comment_db_error() {
		return new WP_Error( 'db_error', __( 'Could not save your comment.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Concealed missing comment.
	 *
	 * @return WP_Error
	 */
	private function comment_not_found() {
		return new WP_Error( 'rest_not_found', __( 'Comment not found.', 'free-library' ), array( 'status' => 404 ) );
	}

	/**
	 * Invalid current subtree.
	 *
	 * @return WP_Error
	 */
	private function comment_tree_error() {
		return new WP_Error( 'comment_tree_invalid', __( 'The comment tree could not be deleted safely.', 'free-library' ), array( 'status' => 409 ) );
	}

	/**
	 * Transaction admission and checked start.
	 *
	 * @return true|WP_Error
	 */
	private function begin_comment_transaction() {
		global $wpdb;
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return new WP_Error( 'comment_transaction_not_owned', __( 'Comment mutation requires an idle transaction.', 'free-library' ), array( 'status' => 500 ) );
		}
		foreach ( array( 'items', 'comments' ) as $name ) {
			$engine = $this->checked_comment_db( 'get_var', array( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', Free_Library_Database::instance()->get_table_name( $name ) ) ) );
			if ( is_wp_error( $engine ) ) {
				return new WP_Error( 'db_error', __( 'Could not verify comment storage.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( ! is_string( $engine ) || 'innodb' !== strtolower( $engine ) ) {
				return new WP_Error( 'comment_storage_not_transactional', __( 'Comment changes require transactional storage.', 'free-library' ), array( 'status' => 503 ) );
			}
		}
		$result = $this->checked_comment_db( 'query', array( 'START TRANSACTION' ) );
		$state  = Free_Library_Transaction_State::is_active( $wpdb );
		if ( ! in_array( $result, array( 0, 1 ), true ) ) {
			if ( true === $state ) {
				return $this->abort_comment_transaction( $this->comment_db_error() );
			}
			return null === $state ? $this->comment_transaction_uncertain() : $this->comment_db_error();
		}
		if ( true !== $state ) {
			return $this->abort_comment_transaction( $this->comment_db_error() );
		}
		return true;
	}

	/**
	 * Unverified completion.
	 *
	 * @return WP_Error
	 */
	private function comment_transaction_uncertain() {
		return new WP_Error(
			'comment_transaction_uncertain',
			__( 'Could not verify comment transaction completion.', 'free-library' ),
			array(
				'status'              => 500,
				'transaction_outcome' => 'unverified',
			)
		);
	}

	/**
	 * End only work owned after this controller's idle admission and start.
	 *
	 * @param WP_Error $error Original operation failure.
	 * @return WP_Error
	 */
	private function abort_comment_transaction( $error ) {
		global $wpdb;
		$result = $this->checked_comment_db( 'query', array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
		if ( ! in_array( $result, array( 0, 1 ), true ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return $this->comment_transaction_uncertain();
		}
		return $error;
	}

	/**
	 * Verified durable completion or finite uncertainty.
	 *
	 * @return true|WP_Error
	 */
	private function commit_comment_transaction() {
		global $wpdb;
		if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return $this->abort_comment_transaction(
				new WP_Error(
					'db_error',
					__( 'Could not save your comment.', 'free-library' ),
					array(
						'status'              => 500,
						'transaction_outcome' => 'unverified',
					)
				)
			);
		}
		$result = $this->checked_comment_db( 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
		if ( ! in_array( $result, array( 0, 1 ), true ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			$error = new WP_Error(
				'db_error',
				__( 'Could not save your comment.', 'free-library' ),
				array(
					'status'              => 500,
					'transaction_outcome' => 'unverified',
				)
			);
			return $this->abort_comment_transaction( $error );
		}
		return true;
	}

	/**
	 * Admit canonical database integers before any narrowing cast.
	 *
	 * @param mixed $value Candidate database value.
	 * @param bool  $positive Require positive instead of nonnegative.
	 * @return bool
	 */
	private function canonical_comment_integer( $value, $positive = false ) {
		if ( is_int( $value ) ) {
			return $positive ? $value > 0 : $value >= 0;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
			return false;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return false;
		}
		return ! $positive || '0' !== $value;
	}

	/**
	 * Read a current comment under the owning item lock.
	 *
	 * @param int $comment_id Expected comment ID.
	 * @return object|null|WP_Error
	 */
	private function locked_comment( $comment_id ) {
		global $wpdb;
		$result = $this->checked_comment_db( 'get_row', array( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1 FOR UPDATE', Free_Library_Database::instance()->get_table_name( 'comments' ), $comment_id ) ) );
		return null === $result || is_object( $result ) ? $result : $this->comment_db_error();
	}

	/**
	 * Prove the identity and finite shapes required by mutation comparisons.
	 *
	 * @param mixed $row Database row.
	 * @param int   $comment_id Expected identity.
	 * @return bool
	 */
	private function valid_comment_row( $row, $comment_id ) {
		if ( ! is_object( $row ) || is_wp_error( $row ) ) {
			return false;
		}
		foreach ( array( 'id', 'item_id', 'user_id', 'parent_id', 'rating' ) as $field ) {
			// A removed placeholder is authorless, so user_id 0 is a valid stored value.
			if ( ! $this->canonical_comment_integer( $row->$field ?? null, in_array( $field, array( 'id', 'item_id' ), true ) ) ) {
				return false;
			}
		}
		foreach ( array( 'content', 'type', 'status', 'date_created' ) as $field ) {
			if ( ! isset( $row->$field ) || ! is_string( $row->$field ) ) {
				return false;
			}
		}
		return $comment_id === (int) $row->id;
	}

	/**
	 * Prove all canonical persisted fields; numbers may be DB decimal strings.
	 *
	 * @param mixed                $row Current row.
	 * @param int                  $comment_id Expected identity.
	 * @param array<string, mixed> $data Expected canonical tuple.
	 * @return bool
	 */
	private function comment_tuple_matches( $row, $comment_id, $data ) {
		if ( ! $this->valid_comment_row( $row, $comment_id ) ) {
			return false;
		}
		foreach ( array( 'item_id', 'user_id', 'parent_id', 'rating' ) as $field ) {
			if ( ! $this->canonical_comment_integer( $data[ $field ] ?? null, in_array( $field, array( 'item_id', 'user_id' ), true ) ) || (int) $row->$field !== (int) $data[ $field ] ) {
				return false;
			}
		}
		foreach ( array( 'content', 'type', 'status', 'date_created' ) as $field ) {
			if ( ( $data[ $field ] ?? null ) !== $row->$field ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Obtain only expected item identity outside the owned transaction.
	 *
	 * @param int $comment_id Expected identity.
	 * @return object|WP_Error
	 */
	private function read_comment_for_mutation( $comment_id ) {
		global $wpdb;
		$row = $this->checked_comment_db( 'get_row', array( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', Free_Library_Database::instance()->get_table_name( 'comments' ), $comment_id ) ) );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return $this->valid_comment_row( $row, $comment_id ) ? $row : $this->comment_not_found();
	}

	/**
	 * Lock item first and reprove the established metadata policy.
	 *
	 * @param int             $item_id Expected item identity.
	 * @param WP_REST_Request $request Request credentials.
	 * @return object|WP_Error
	 */
	private function lock_comment_item( $item_id, $request ) {
		global $wpdb;
		$item = $this->checked_comment_db( 'get_row', array( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1 FOR UPDATE', Free_Library_Database::instance()->get_table_name( 'items' ), $item_id ) ) );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_object( $item ) || ! $this->canonical_comment_integer( $item->id ?? null, true ) || $item_id !== (int) $item->id || ! isset( $item->status ) || ! is_string( $item->status ) ) {
			return new WP_Error( 'rest_not_found', __( 'Library item not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$permission = $this->check_current_item_access_permission( $item, $request );
		return is_wp_error( $permission ) ? $permission : $item;
	}

	/**
	 * Reprove current root ownership after the item-first lock.
	 *
	 * @param int             $comment_id Expected root.
	 * @param int             $item_id Expected item.
	 * @param WP_REST_Request $request Request credentials.
	 * @return object|WP_Error
	 */
	private function lock_mutation_root( $comment_id, $item_id, $request ) {
		$item = $this->lock_comment_item( $item_id, $request );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$row = $this->locked_comment( $comment_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $this->valid_comment_row( $row, $comment_id ) || $item_id !== (int) $row->item_id || ( get_current_user_id() !== (int) $row->user_id && ! free_library_is_editor_or_admin() ) ) {
			return $this->comment_not_found();
		}
		return $row;
	}

	/**
	 * Attempt the existing owner notification after committed creation.
	 *
	 * @param int $comment_id Committed comment identity.
	 * @return false|null
	 */
	private function notify_comment_owner( $comment_id ) {
		try {
			$buddypress = function_exists( 'bp_notifications_add_notification' );
			// A BuddyPress host without its clock is incomplete: skip, as before.
			if ( $buddypress && ! function_exists( 'bp_core_current_time' ) ) {
				return false;
			}

			global $wpdb;
			$db_manager     = Free_Library_Database::instance();
			$comments_table = $db_manager->get_table_name( 'comments' );
			$items_table    = $db_manager->get_table_name( 'items' );

	        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The comments table identifier is fixed by Free_Library_Database and the comment ID is prepared.
			$comment = $wpdb->get_row( $wpdb->prepare( "SELECT user_id, item_id, type FROM {$comments_table} WHERE id = %d", $comment_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $comment ) {
				return false;
			}

	        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items table identifier is fixed by Free_Library_Database and the item ID is prepared.
			$item = $wpdb->get_row( $wpdb->prepare( "SELECT id, author_id FROM {$items_table} WHERE id = %d", $comment->item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $item ) {
				return false;
			}

			// If commenter is the author, do nothing.
			if ( (int) $comment->user_id === (int) $item->author_id ) {
				return null;
			}

			Free_Library_Comment_Events_Adapter::notify_comment_item_owner(
				array(
					'user_id'           => $item->author_id,
					'item_id'           => $comment_id,
					'secondary_item_id' => $item->id,
					'component_name'    => FREE_LIBRARY_PREFIX,
					'component_action'  => 'new_library_comment_rating',
					'date_notified'     => $buddypress ? bp_core_current_time() : gmdate( 'Y-m-d H:i:s' ),
					'is_new'            => 1,
				)
			);
			return null;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Read and prove the direct replies of a locked comment.
	 *
	 * @param int $comment_id Locked comment.
	 * @return int[]|WP_Error
	 */
	private function locked_comment_children( $comment_id ) {
		global $wpdb;
		$table    = Free_Library_Database::instance()->get_table_name( 'comments' );
		$children = $this->checked_comment_db( 'get_col', array( $wpdb->prepare( 'SELECT id FROM %i WHERE parent_id = %d ORDER BY id ASC FOR UPDATE', $table, $comment_id ) ) );
		if ( is_wp_error( $children ) || ! is_array( $children ) ) {
			return new WP_Error( 'db_error', __( 'Could not inspect comment replies.', 'free-library' ), array( 'status' => 500 ) );
		}
		$child_ids = array();
		foreach ( $children as $child_id ) {
			if ( ! $this->canonical_comment_integer( $child_id, true ) || isset( $child_ids[ (int) $child_id ] ) ) {
				return $this->comment_tree_error();
			}
			$child_ids[ (int) $child_id ] = true;
		}
		return array_keys( $child_ids );
	}

	/**
	 * Delete one locked comment and prove its absence.
	 *
	 * @param int $comment_id Locked comment.
	 * @param int $item_id Expected item.
	 * @return true|WP_Error
	 */
	private function delete_locked_comment( $comment_id, $item_id ) {
		$result = $this->checked_comment_db(
			'delete',
			array(
				Free_Library_Database::instance()->get_table_name( 'comments' ),
				array(
					'id'      => $comment_id,
					'item_id' => $item_id,
				),
				array( '%d', '%d' ),
			)
		);
		if ( 1 !== $result || null !== $this->locked_comment( $comment_id ) ) {
			return $this->comment_db_error();
		}
		return true;
	}

	/**
	 * Build and publish the existing policy-gated comment activity.
	 *
	 * @param int $comment_id Committed comment identity.
	 * @return mixed Raw provider result, or false when the attempt cannot complete.
	 */
	private function add_buddypress_activity_for_comment( $comment_id ) {
		try {
			global $wpdb;
			$db_manager     = Free_Library_Database::instance();
			$comments_table = $db_manager->get_table_name( 'comments' );
			$items_table    = $db_manager->get_table_name( 'items' );

	        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The comments table identifier is fixed by Free_Library_Database and the comment ID is prepared.
			$comment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$comments_table} WHERE id = %d", $comment_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $comment ) {
				return false;
			}

	        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items table identifier is fixed by Free_Library_Database and the item ID is prepared.
			$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $comment->item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $item || ! free_library_item_allows_public_activity( $item ) ) {
				return false;
			}

			$user_id   = $comment->user_id;
			$user_link = Free_Library_Comment_Events_Adapter::get_comment_activity_actor_link( $user_id );
			$item_url  = free_library_get_item_permalink( $item->id );
			$item_link = '<a href="' . esc_url( $item_url ) . '">' . esc_html( stripslashes( $item->title ) ) . '</a>';

			$activity_type = ( 'review' === $comment->type ) ? 'new_library_review' : 'new_library_comment';

			if ( 'review' === $comment->type ) {
				/* translators: 1: Comment author link, 2: Library item link. */
				$action_text = sprintf( __( '%1$s reviewed %2$s in the library', 'free-library' ), $user_link, $item_link );
			} else {
				/* translators: 1: Comment author link, 2: Library item link. */
				$action_text = sprintf( __( '%1$s commented on %2$s in the library', 'free-library' ), $user_link, $item_link );
			}

			$content = '[free-library-comment-activity-card comment_id="' . intval( $comment_id ) . '"]';

			return Free_Library_Comment_Events_Adapter::publish_comment_activity(
				array(
					'user_id'           => $user_id,
					'component'         => FREE_LIBRARY_PREFIX,
					'type'              => $activity_type,
					'action'            => $action_text,
					'content'           => $content,
					'primary_link'      => $item_url . '#comment-' . $comment_id,
					'item_id'           => $comment->item_id,
					'secondary_item_id' => $comment_id,
				)
			);
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Hydrate a verified committed comment and preserve its identity on failures.
	 *
	 * @param int $comment_id Committed comment identity.
	 * @return array<string, mixed>|WP_Error|null
	 */
	private function get_saved_comment_data( $comment_id ) {
		try {
			$comment = Free_Library_Comment_Read_Service::read_one( (int) $comment_id );
			if ( is_array( $comment ) ) {
				$comment = Free_Library_Comment_Read_Service::format_one( $comment );
			}
			if ( ! is_wp_error( $comment ) ) {
				return $comment;
			}

			$code    = $comment->get_error_code();
			$message = $comment->get_error_message();
		} catch ( Throwable $error ) {
			$code    = 'db_error';
			$message = __( 'Could not load the comment.', 'free-library' );
		}

		return new WP_Error(
			$code,
			$message,
			array(
				'status'        => 500,
				'comment_saved' => true,
				'comment_id'    => $comment_id,
			)
		);
	}


	/**
	 * Check the current WordPress authentication state.
	 *
	 * @return bool
	 */
	public function check_logged_in() {
		return is_user_logged_in();
	}

	/**
	 * Apply existing item metadata access to a comment read.
	 *
	 * @param WP_REST_Request $request Request credentials and item identity.
	 * @return true|WP_Error
	 */
	public function check_item_read_permission( $request ) {
		return $this->check_item_access_permission( (int) $request['item_id'], $request );
	}

	/**
	 * Load the item before applying current metadata access.
	 *
	 * @param int             $item_id Requested item identity.
	 * @param WP_REST_Request $request Request credential context.
	 * @return true|WP_Error
	 */
	private function check_item_access_permission( $item_id, $request ) {
		$item = $this->get_item_by_id( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return new WP_Error(
				'rest_not_found',
				__( 'Library item not found.', 'free-library' ),
				array( 'status' => 404 )
			);
		}

		return $this->check_current_item_access_permission( $item, $request );
	}

	/**
	 * Reprove the existing metadata policy against the supplied current row.
	 *
	 * @param object          $item Current item.
	 * @param WP_REST_Request $request Request credential context.
	 * @return true|WP_Error
	 */
	private function check_current_item_access_permission( $item, $request ) {
		if ( 'publish' !== (string) $item->status && ! free_library_user_can_edit_item( $item ) ) {
			return new WP_Error(
				'rest_not_found',
				__( 'Library item not found.', 'free-library' ),
				array( 'status' => 404 )
			);
		}

		$share_token = free_library_get_request_share_token( $request );
		// Comments carry members' names: a share link does not show them, and a
		// visitor who brings one is answered as if the item were hidden.
		if (
			( Free_Library_Share_Link_Token::is_link( $share_token ) && ! is_user_logged_in() )
			|| ! class_exists( 'Free_Library_Policy_Service', false )
			|| ! function_exists( 'free_library_can_user_access_item' )
			|| ! Free_Library_Policy_Service::decide_item_metadata_view( $item, Free_Library_Share_Link_Token::is_link( $share_token ) ? '' : $share_token )['allowed']
		) {
			return new WP_Error(
				'rest_not_found',
				__( 'Library item not found.', 'free-library' ),
				array( 'status' => 404 )
			);
		}

		return true;
	}

	/**
	 * Require authentication and current item metadata access.
	 *
	 * @param WP_REST_Request $request Request credentials and item identity.
	 * @return true|WP_Error
	 */
	public function check_item_comment_permission( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'Authentication is required.', 'free-library' ),
				array( 'status' => 401 )
			);
		}
		return $this->check_item_read_permission( $request );
	}

	/**
	 * Read the current item without compatibility writes.
	 *
	 * @param int $item_id Requested item identity.
	 * @return object|WP_Error|null
	 */
	private function get_item_by_id( $item_id ) {
		global $wpdb;
		$item_id = (int) $item_id;
		if ( $item_id <= 0 ) {
			return null;
		}

		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );
		$item        = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d LIMIT 1", $item_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items table identifier is fixed by Free_Library_Database and the item ID is prepared.
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'Could not load the Library item.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $item;
	}

	/**
	 * Conceal comments unavailable to the current owner or editor.
	 *
	 * @param WP_REST_Request $request Request credentials and comment identity.
	 * @return true|WP_Error
	 */
	public function check_comment_permissions( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'Authentication is required.', 'free-library' ),
				array( 'status' => 401 )
			);
		}
		$comment_id = (int) $request['id'];
		if ( ! $comment_id ) {
			return new WP_Error(
				'rest_not_found',
				__( 'Comment not found.', 'free-library' ),
				array( 'status' => 404 )
			);
		}

		global $wpdb;
		$db_manager     = Free_Library_Database::instance();
		$comments_table = $db_manager->get_table_name( 'comments' );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The comments table identifier is fixed by Free_Library_Database and the comment ID is prepared.
		$comment = $wpdb->get_row( $wpdb->prepare( "SELECT user_id, item_id FROM {$comments_table} WHERE id = %d", $comment_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'Could not load the comment.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $comment ) {
			return new WP_Error(
				'rest_not_found',
				__( 'Comment not found.', 'free-library' ),
				array( 'status' => 404 )
			);
		}

		// What is said about a private work is no librarian's to look after, also when it was lent to one.
		if ( get_current_user_id() != $comment->user_id && ( ! free_library_is_editor_or_admin() || ( Free_Library_Own_Works::are_kept() && Free_Library_Own_Works::is_anothers( free_library_get_item_for_permissions( (int) $comment->item_id ) ) ) ) ) {
			return new WP_Error(
				'rest_not_found',
				__( 'Comment not found.', 'free-library' ),
				array( 'status' => 404 )
			);
		}

		return $this->check_item_access_permission( (int) $comment->item_id, $request );
	}
}

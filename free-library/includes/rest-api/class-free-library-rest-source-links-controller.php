<?php
/**
 * REST routes for items whose file in a server folder is gone or has changed.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-service.php';
}
if ( ! trait_exists( 'Free_Library_REST_Source_Items', false ) ) {
	require_once __DIR__ . '/trait-free-library-rest-source-items.php';
}

/**
 * Thin transport over the reconciliation and link stores. Answers name files
 * and folders within their source, never a server path.
 */
class Free_Library_REST_Source_Links_Controller extends WP_REST_Controller {
	use Free_Library_REST_Source_Items;

	/** Most links accepted in one request. */
	const MAX_ACCEPT = 200;
	/** Longest a request works on a copy. */
	const COPY_SECONDS = 15;
	/** Links in a page of the list, unless asked otherwise. */
	const PER_PAGE = 50;

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'source-links';

	/**
	 * Precomposed ports by name. A missing one is composed on first use.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Initialize the configured namespace.
	 *
	 * @param array<string,mixed> $ports Keys: service, store, link_store, copy_store, copier (objects); may_edit, read_item (callables).
	 */
	public function __construct( array $ports = array() ) {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->ports     = $ports;
	}

	/**
	 * Register the routes for lost and changed files.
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
					'callback'            => array( $this, 'get_links' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/accept',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'accept' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/copy',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'copy' ),
					'permission_callback' => array( $this, 'copy_permissions_check' ),
				),
			)
		);

		// Refusals too must stay out of every cache, and they pass no callback.
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Mark every answer of these routes private.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		$base = '/' . $this->namespace . '/' . $this->rest_base;
		if ( $response instanceof WP_REST_Response && ( $request->get_route() === $base || 0 === strpos( $request->get_route(), $base . '/' ) ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * Whoever may edit the item and its files may copy one of them.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function copy_permissions_check( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		$item_id = $this->item_of( self::number( $request->get_param( 'version_id' ) ) );
		if ( $item_id instanceof WP_Error ) {
			return $item_id;
		}
		$writable = function_exists( 'free_library_assert_item_library_writable' ) ? free_library_assert_item_library_writable( $item_id ) : true;
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		if ( ! function_exists( 'free_library_user_can_edit_item' ) || ! free_library_user_can_edit_item( $item_id, array(), (int) get_current_user_id() ) ) {
			if ( Free_Library_Policy_Service::conceals_item( free_library_get_item_for_permissions( $item_id ) ) ) {
				return $this->refusal( array( 'reason_code' => 'not_found' ) );
			}
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Copy one file of a source into the Library, for at most 15 seconds. The
	 * screen asks again while the answer is `copying`.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function copy( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$version_id = self::number( $request->get_param( 'version_id' ) );
		$item_id    = $this->item_of( $version_id );
		if ( $item_id instanceof WP_Error ) {
			return $item_id;
		}
		$this->ports['link_store'] ??= Free_Library_Source_Composition::link_store();
		$link                        = $this->ports['link_store']->read_by_version( array( 'item_version_id' => $version_id ) );
		if ( 'ok' === $link['state'] && 'copied' !== $link['link']['link_mode'] ) {
			$place = $this->ports['link_store']->read_location( array( 'link_uuid' => $link['link']['link_uuid'] ) );
			if ( 'ok' !== $place['state'] ) {
				return $this->refusal( $place );
			}
			if ( $this->service()->any_removing( array( $place['source_uuid'] ) ) ) {
				return $this->refusal( array( 'reason_code' => 'being_removed' ) );
			}
		}
		if ( ! isset( $this->ports['copier'] ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-copy-into-library.php';
			$this->ports['copier'] = new Free_Library_Copy_Into_Library();
		}
		$outcome = $this->ports['copier']->copy( $version_id, (int) get_current_user_id(), microtime( true ) + self::COPY_SECONDS );
		if ( 'unlinked' === $outcome['state'] ) {
			return $this->refusal( array( 'reason_code' => 'not_linked' ) );
		}
		$state   = 'busy' === $outcome['state'] ? 'copying' : $outcome['state'];
		$version = null;
		$item    = $this->item_for_edit( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( 'copied' === $state ) {
			foreach ( (array) ( $item['versions'] ?? array() ) as $row ) {
				$row = (array) $row;
				if ( $version_id === (int) ( $row['id'] ?? 0 ) ) {
					$version = $row;
					break;
				}
			}
		}
		return new WP_REST_Response(
			array(
				'state'            => $state,
				'reason'           => null === $outcome['reason'] ? null : Free_Library_Copy_Into_Library::sentence( $outcome['reason'] ),
				'content_revision' => (int) ( $item['content_revision'] ?? 0 ),
				'version'          => $version,
			),
			200
		);
	}

	/**
	 * The item a version belongs to.
	 *
	 * @param int $version_id Version.
	 * @return int|WP_Error
	 */
	private function item_of( int $version_id ) {
		if ( $version_id < 1 ) {
			return $this->refusal( array( 'reason_code' => 'invalid_request' ) );
		}
		$this->ports['copy_store'] ??= Free_Library_Source_Composition::copy_store();
		$version                     = $this->ports['copy_store']->version( $version_id );
		if ( null === $version ) {
			return $this->refusal( array( 'reason_code' => 'transient_failure' ) );
		}
		if ( false === $version || (int) $version->item_id < 1 ) {
			return $this->refusal( array( 'reason_code' => 'not_found' ) );
		}
		return (int) $version->item_id;
	}

	/**
	 * An item as `GET /items/{id}?context=edit` gives it.
	 *
	 * @param int $item_id Item.
	 * @return array<string,mixed>|WP_Error
	 */
	private function item_for_edit( int $item_id ) {
		if ( ! isset( $this->ports['read_item'] ) ) {
			if ( ! class_exists( 'Free_Library_Item_Read_Service', false ) ) {
				require_once dirname( __DIR__ ) . '/services/class-free-library-item-read-service.php';
			}
			$this->ports['read_item'] = array( new Free_Library_Item_Read_Service(), 'get_item_for_edit' );
		}
		$item = call_user_func( $this->ports['read_item'], $item_id );
		return is_wp_error( $item ) ? $item : (array) $item;
	}

	/**
	 * One page of the items whose file is gone or waits for a review.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_links( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source = $request->get_param( 'source' );
		$state  = $request->get_param( 'state' );
		if ( 'removed' === $source ) {
			return $this->removed( $request, (string) $state );
		}
		$result = $this->store()->list_page(
			array(
				'source_uuid' => '' === $source ? null : $source,
				'state'       => '' === $state ? null : $state,
				'page'        => self::number( $request->get_param( 'page' ) ?? 1 ),
				'per_page'    => self::number( $request->get_param( 'per_page' ) ?? self::PER_PAGE ),
			)
		);
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		return new WP_REST_Response(
			array(
				'total'  => $result['total'],
				'rows'   => $this->shown( $result['rows'] ),
				'counts' => $result['counts'],
			),
			200
		);
	}

	/**
	 * One page of the files whose source was removed. All of them are gone.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @param string          $state   State asked for, or an empty string.
	 * @return WP_REST_Response|WP_Error
	 */
	private function removed( $request, string $state ) {
		if ( ! in_array( $state, array( '', 'gone', 'changed' ), true ) ) {
			return $this->refusal( array( 'reason_code' => 'invalid_request' ) );
		}
		$result = $this->store()->unlinked_page(
			self::number( $request->get_param( 'page' ) ?? 1 ),
			self::number( $request->get_param( 'per_page' ) ?? self::PER_PAGE )
		);
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		$rows = array();
		foreach ( 'changed' === $state ? array() : $result['rows'] as $version ) {
			$rows[] = array(
				'id'          => $version['link_uuid'],
				'revision'    => 0,
				'state'       => 'gone',
				'source'      => array(
					'id'    => 'removed',
					'label' => '',
				),
				'folder'      => '',
				'file'        => $version['file'],
				'item'        => $this->seen_to_edit( $version['item_id'] ) ?? array( 'hidden' => true ),
				'version_id'  => $version['version_id'],
				// Nothing records when the source went.
				'since'       => '',
				'doubt'       => null,
				'may_accept'  => false,
			);
		}
		return new WP_REST_Response(
			array(
				'total'  => 'changed' === $state ? 0 : $result['total'],
				'rows'   => $rows,
				'counts' => array(
					'gone'    => $result['total'],
					'changed' => 0,
				),
			),
			200
		);
	}

	/**
	 * Accept the changed content of held files, as they were last read.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function accept( $request ) {
		$rows = self::wanted( $request->get_param( 'rows' ) );
		if ( null === $rows ) {
			return $this->refusal( array( 'reason_code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$read = $this->store()->read( array_keys( $rows ) );
		if ( 'ok' !== $read['state'] ) {
			return $this->refusal( $read );
		}
		if ( $this->service()->any_removing( array_column( $read['rows'], 'source_uuid' ) ) ) {
			return $this->refusal( array( 'reason_code' => 'being_removed' ) );
		}
		$links  = array_column( $read['rows'], null, 'link_uuid' );
		$actor  = (int) get_current_user_id();
		$done   = 0;
		$failed = array();
		foreach ( $rows as $uuid => $revision ) {
			$reason = $this->accept_one( $actor, $links[ $uuid ] ?? null, $revision );
			// What was accepted before stays accepted, so the answer has to say so.
			if ( 'unavailable' === $reason && 0 === $done ) {
				return $this->refusal( array( 'reason_code' => 'transient_failure' ) );
			}
			if ( null === $reason ) {
				++$done;
			} else {
				$failed[] = array(
					'id'     => $uuid,
					'reason' => $reason,
				);
			}
		}
		return new WP_REST_Response(
			array(
				'done'   => $done,
				'failed' => $failed,
			),
			200
		);
	}

	/**
	 * Accept one held link.
	 *
	 * @param int                      $actor    Acting user.
	 * @param array<string,mixed>|null $link     Link as the store reads it, or null when it is no more.
	 * @param int                      $revision The revision the person saw.
	 * @return string|null Null when accepted, or why not.
	 */
	private function accept_one( int $actor, ?array $link, int $revision ): ?string {
		if ( null === $link || ! $link['file_there'] ) {
			return 'gone';
		}
		if ( $revision !== $link['revision'] || 'held' !== $link['state'] ) {
			return 'changed_since';
		}
		if ( ! $this->may_edit( $actor, $link['item_id'] ) ) {
			return 'not_yours';
		}
		if ( ! $link['analysed'] ) {
			return 'not_read_yet';
		}
		$this->ports['link_store'] ??= Free_Library_Source_Composition::link_store();
		$result                      = $this->ports['link_store']->accept_change(
			array(
				'link_uuid'         => $link['link_uuid'],
				'expected_revision' => $revision,
				'evidence'          => $link['evidence'],
				'actor'             => $actor,
			)
		);
		if ( 'ok' === $result['state'] ) {
			return null;
		}
		return 'unavailable' === $result['state'] ? 'unavailable' : 'changed_since';
	}

	/**
	 * Turn stored rows into the screen's.
	 *
	 * @param list<array<string,mixed>> $stored Rows of the store.
	 * @return list<array<string,mixed>>
	 */
	private function shown( array $stored ): array {
		if ( ! $stored ) {
			return array();
		}
		$places = $this->service()->places( array_column( $stored, 'source_uuid' ) );
		$actor  = (int) get_current_user_id();
		$rows   = array();
		foreach ( $stored as $link ) {
			$changed = 'held' === $link['state'];
			$place   = $places[ $link['source_uuid'] ];
			$slash   = strrpos( $link['locator'], '/' );
			$rows[]  = array(
				'id'          => $link['link_uuid'],
				'revision'    => $link['revision'],
				'state'       => $changed ? 'changed' : 'gone',
				'source'      => array(
					'id'    => $link['source_uuid'],
					'label' => $place['label'],
				),
				'folder'      => self::within( false === $slash ? '' : substr( $link['locator'], 0, $slash ), $place['folder'] ),
				'file'        => false === $slash ? $link['locator'] : substr( $link['locator'], $slash + 1 ),
				'item'        => $this->seen_to_edit( $link['item_id'] ) ?? array( 'hidden' => true ),
				'version_id'  => $link['version_id'],
				'since'       => str_replace( ' ', 'T', $link['updated_at'] ) . 'Z',
				'doubt' => $changed ? $link['doubt'] : null,
				'may_accept'  => $changed && $link['file_there'] && $link['analysed'] && $this->may_edit( $actor, $link['item_id'] ),
			);
		}
		return $rows;
	}

	/**
	 * Whether a person may edit an item.
	 *
	 * @param int $actor   Account.
	 * @param int $item_id Item.
	 */
	private function may_edit( int $actor, int $item_id ): bool {
		if ( ! isset( $this->ports['may_edit'] ) ) {
			// Composing the store loads the class.
			Free_Library_Source_Composition::review_store();
			$this->ports['may_edit'] = array( 'Free_Library_Source_Review_Store', 'may_edit_item' );
		}
		return (bool) call_user_func( $this->ports['may_edit'], $actor, $item_id );
	}

	/**
	 * The revision by link of a request to accept, or null when it is not one.
	 *
	 * @param mixed $rows Raw rows with id and revision.
	 * @return array<string,int>|null
	 */
	private static function wanted( $rows ): ?array {
		if ( ! is_array( $rows ) || array() === $rows || count( $rows ) > self::MAX_ACCEPT ) {
			return null;
		}
		$wanted = array();
		foreach ( $rows as $row ) {
			$id       = is_array( $row ) ? ( $row['id'] ?? null ) : null;
			$revision = is_array( $row ) ? self::number( $row['revision'] ?? null ) : 0;
			if ( ! is_string( $id ) || 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $id ) || $revision < 1 || isset( $wanted[ $id ] ) ) {
				return null;
			}
			$wanted[ $id ] = $revision;
		}
		return $wanted;
	}

	/**
	 * A whole number from a request, or zero, which is refused.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function number( $value ): int {
		return ( is_int( $value ) || is_string( $value ) ) && 1 === preg_match( '/^[0-9]{1,9}$/D', (string) $value ) ? (int) $value : 0;
	}

	/**
	 * Refuse while the source tables are not ready.
	 *
	 * @return WP_Error|null
	 */
	private function not_ready(): ?WP_Error {
		return 'ready' === $this->service()->setup()['setup'] ? null : $this->refusal( array( 'reason_code' => 'not_ready' ) );
	}

	/**
	 * Turn a store's refusal into a sentence that says what to do.
	 *
	 * @param array<string,mixed> $result Store result.
	 * @return WP_Error
	 */
	private function refusal( array $result ): WP_Error {
		$code    = (string) $result['reason_code'];
		$status  = 503;
		$message = __( 'The sources could not be read or changed just now. Try again in a moment; if it goes on, check the server’s error log.', 'free-library' );
		if ( 'invalid_request' === $code ) {
			$status  = 400;
			$message = __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' );
		} elseif ( 'not_found' === $code ) {
			$status  = 404;
			$message = __( 'This file is no longer part of an item.', 'free-library' );
		} elseif ( 'not_linked' === $code ) {
			$status  = 409;
			$message = __( 'This file is not read from a source.', 'free-library' );
		} elseif ( 'being_removed' === $code ) {
			$status  = 409;
			$message = __( 'This source is being removed.', 'free-library' );
		} elseif ( 'not_ready' === $code ) {
			$message = __( 'The source tables are not ready. Set up sources first.', 'free-library' );
		}
		return new WP_Error( 'source_' . $code, $message, array( 'status' => $status ) );
	}

	/** The source service. */
	private function service(): Free_Library_Source_Service {
		$this->ports['service'] ??= new Free_Library_Source_Service();
		return $this->ports['service'];
	}

	/** The store of what reconciliation found. */
	private function store(): object {
		$this->ports['store'] ??= Free_Library_Source_Composition::reconciliation_store();
		return $this->ports['store'];
	}
}

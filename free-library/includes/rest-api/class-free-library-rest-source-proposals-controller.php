<?php
/**
 * REST routes for the review list of what source folders hold.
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
if ( ! class_exists( 'Free_Library_Own_Works', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
}
if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-owners.php';
}

/**
 * Thin transport over the review store. A match is matched again when it is
 * shown, and goes through the policy service for the person asking. Answers
 * name files and folders within their source, never a server path.
 */
class Free_Library_REST_Source_Proposals_Controller extends WP_REST_Controller {
	use Free_Library_REST_Source_Items;

	/** Widest cover the list is sent. */
	const COVER_WIDTH = 160;
	/** Largest original sent when the server cannot resize. */
	const MAX_ORIGINAL_COVER_BYTES = 204800;
	/** Largest drawn page sent as it is. */
	const MAX_PAGE_BYTES = 368640;
	/** How long the browser keeps a cover. */
	const COVER_CACHE = 'private, max-age=86400';

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Proposals route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'source-proposals';

	/**
	 * Precomposed ports by name. A missing one is composed on first use.
	 *
	 * @var array<string,object>
	 */
	private $ports;

	/**
	 * Initialize the configured namespace.
	 *
	 * @param array<string,object> $ports Keys: service, review_store, proposal_store, matcher, covers, lookup_store and checks.
	 */
	public function __construct( array $ports = array() ) {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->ports     = $ports;
	}

	/**
	 * Register the routes for proposals.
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
					'callback'            => array( $this, 'get_proposals' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/decide',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'decide' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/merge',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'merge' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'edit' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/split',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'split' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/cover',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_cover' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<uuid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/pages/(?P<page>[1-8])',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_page' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_cover' ), 10, 4 );

		// Refusals too must stay out of every cache, and they pass no callback.
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Mark every answer of these routes private. A cover may be kept by the browser.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		$base = '/' . $this->namespace . '/' . $this->rest_base;
		if ( $response instanceof WP_REST_Response && ( $request->get_route() === $base || 0 === strpos( $request->get_route(), $base . '/' ) ) && ! $this->is_cover( $response, $request ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * Send a cover's bytes as they are, where WordPress would encode them as JSON.
	 *
	 * The headers are set here because WordPress has just told a signed-in
	 * person's browser to keep nothing.
	 *
	 * @param mixed           $served  Whether the request has been served.
	 * @param mixed           $result  REST response.
	 * @param WP_REST_Request $request Current request.
	 * @param WP_REST_Server  $server  Native server.
	 * @return mixed
	 */
	public function serve_cover( $served, $result, $request, $server ) {
		if ( $served || ! $result instanceof WP_REST_Response || ! $this->is_cover( $result, $request ) ) {
			return $served;
		}
		$server->send_header( 'Cache-Control', $result->get_headers()['Cache-Control'] );
		$server->remove_header( 'Expires' );
		if ( 'HEAD' !== $request->get_method() ) {
			echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Image bytes under an image content type and nosniff.
		}
		return true;
	}

	/**
	 * Whether an answer carries a cover or a page.
	 *
	 * @param WP_REST_Response $response REST response.
	 * @param WP_REST_Request  $request  Current request.
	 */
	private function is_cover( $response, $request ): bool {
		$route = '~^/' . preg_quote( $this->namespace . '/' . $this->rest_base, '~' ) . '/[0-9a-f-]{36}/(?:cover|pages/[1-8])$~D';
		return 200 === $response->get_status() && is_string( $response->get_data() ) && 1 === preg_match( $route, $request->get_route() );
	}

	/**
	 * One page of the list.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_proposals( $request ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$source = $request->get_param( 'source' );
		$result = $this->review_store()->list_page(
			array(
				'schema_version' => 1,
				'source_id'      => '' === $source ? null : $source,
				'filter'         => $request->get_param( 'filter' ) ?? 'to_review',
				'search'         => $request->get_param( 'search' ) ?? '',
				'page'           => self::number( $request->get_param( 'page' ) ?? 1 ),
				'per_page'       => self::number( $request->get_param( 'per_page' ) ?? 50 ),
				'up_to_id'       => $request->get_param( 'up_to_id' ),
			)
		);
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		$rows = $this->shown( $result['rows'] );
		return $rows instanceof WP_Error ? $rows : new WP_REST_Response(
			array(
				'total'    => $result['total'],
				'rows'     => $rows,
				'counts'   => $result['counts'],
				'adding'   => $result['adding'],
				'up_to_id' => $result['up_to_id'],
			),
			200
		);
	}

	/**
	 * The cover of one proposed work, small. The revision in the address only
	 * tells the browser when to ask again.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_cover( $request ) {
		return $this->picture( $request, null );
	}

	/**
	 * A page of one proposed work's PDF as a picture, or its cover as page one.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_page( $request ) {
		return $this->picture( $request, (int) $request['page'] );
	}

	/**
	 * Answer with the image bytes of a work.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @param int|null        $page    Page, or null for the small cover.
	 * @return WP_REST_Response|WP_Error
	 */
	private function picture( $request, ?int $page ) {
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$found = $this->review_store()->read(
			array(
				'schema_version' => 1,
				'proposal_ids'   => array( (string) $request['uuid'] ),
			)
		);
		if ( 'ok' !== $found['state'] ) {
			return $this->refusal( $found );
		}
		$image = null === $page ? $this->covers()->read( $found['rows'][0] ) : $this->covers()->page( $found['rows'][0], $page );
		if ( 'unavailable' === $image['state'] ) {
			return $this->refusal( array( 'reason_code' => 'transient_failure' ) );
		}
		$small = null;
		if ( 'ok' === $image['state'] ) {
			// A drawn page is no larger than asked for; a cover kept by a file may be.
			$small = null === $page
				? self::small_image( $image, self::COVER_WIDTH, self::MAX_ORIGINAL_COVER_BYTES )
				: ( max( $image['width'], $image['height'] ) <= Free_Library_Source_Cover_Service::PICTURE_SIDE && strlen( $image['bytes'] ) <= self::MAX_PAGE_BYTES
					? array(
						'bytes' => $image['bytes'],
						'mime'  => $image['mime'],
					)
					: self::small_image( $image, Free_Library_Source_Cover_Service::PICTURE_SIDE, self::MAX_ORIGINAL_COVER_BYTES ) );
		}
		if ( null === $small ) {
			return new WP_Error(
				null === $page ? 'source_no_cover' : 'source_no_page',
				null === $page ? __( 'This work has no cover to show.', 'free-library' ) : __( 'There is no such page to show.', 'free-library' ),
				array( 'status' => 404 )
			);
		}
		$response = new WP_REST_Response( $small['bytes'], 200 );
		$response->header( 'Content-Type', $small['mime'] );
		$response->header( 'Content-Length', (string) strlen( $small['bytes'] ) );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		// The text of a book stays nowhere, a small cover for a day.
		$response->header( 'Cache-Control', null === $page ? self::COVER_CACHE : 'private, no-store' );
		return $response;
	}

	/**
	 * Skip, ignore, restore, accept, attach, take back or publish.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function decide( $request ) {
		$rows = $request->get_param( 'rows' );
		$all  = $request->get_param( 'all' );
		// A key that is not known might be a misspelt limit, and then this would decide about everything.
		if ( ( null === $rows ) === ( null === $all ) || ( null !== $all && ( ! is_array( $all ) || array_diff( array_keys( $all ), array( 'source', 'filter', 'search', 'up_to_id' ) ) ) ) ) {
			return $this->refusal( array( 'reason_code' => 'invalid_request' ) );
		}
		$not_ready = $this->not_ready();
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$command = array(
			'schema_version' => 1,
			'action'         => $request->get_param( 'action' ),
			'actor'          => (int) get_current_user_id(),
		);
		if ( 'attach' === $command['action'] ) {
			$command['item_id'] = self::number( $request->get_param( 'item_id' ) );
		}
		if ( null !== $request->get_param( 'publish' ) ) {
			$command['publish'] = $request->get_param( 'publish' );
		}
		if ( null !== $rows ) {
			$command['rows'] = self::store_rows( $rows );
		} else {
			$command['all'] = array(
				'source_id' => '' === ( $all['source'] ?? '' ) ? null : $all['source'],
				'filter'    => $all['filter'] ?? null,
				'search'    => $all['search'] ?? '',
				'up_to_id'  => $all['up_to_id'] ?? null,
			);
		}
		$removed = null === $rows
			? $this->refuse_removed( array(), $command['all']['source_id'] )
			: $this->refuse_removed( is_array( $command['rows'] ) ? array_column( $command['rows'], 'proposal_id' ) : array() );
		if ( null !== $removed ) {
			return $removed;
		}
		$result = $this->review_store()->decide( $command );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		// The decision stands either way: a source left without a job shows as stalled.
		foreach ( $result['sources'] as $source_id ) {
			$this->service()->queue_apply( $source_id );
		}
		return new WP_REST_Response(
			array(
				'done'          => $result['done'],
				'changed'       => array_map(
					static function ( array $row ): array {
						return array( 'id' => $row['proposal_id'] );
					},
					$result['changed']
				),
				'changed_count' => $result['changed_count'],
				'more'          => $result['more'],
				'waiting'       => $result['waiting'],
			),
			200
		);
	}

	/**
	 * Correct what is known of one work, and answer with its row in `rows`.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function edit( $request ) {
		$not_ready = $this->not_ready();
		$not_ready = $not_ready ?? $this->refuse_removed( array( (string) $request['uuid'] ) );
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$edit   = fn(): array => $this->review_store()->edit(
			array(
				'schema_version' => 1,
				'proposal_id'    => (string) $request['uuid'],
				'revision'       => $request->get_param( 'revision' ),
				'edits'          => $request->get_param( 'edits' ),
				'actor'          => (int) get_current_user_id(),
			)
		);
		$checks = $this->checks();
		$result = null === $checks ? $edit() : $checks->by_person( (string) $request['uuid'], array_keys( (array) $request->get_param( 'edits' ) ), $edit );
		if ( 'ok' !== $result['state'] ) {
			return $this->refusal( $result );
		}
		return $this->answer_rows( $this->saved_rows( array( (string) $request['uuid'] ) ) );
	}

	/**
	 * Put several proposals together, and answer with the row that remains.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function merge( $request ) {
		return $this->answer_rows( $this->arrange( 'merge', self::store_rows( $request->get_param( 'rows' ) ) ) );
	}

	/**
	 * Separate the files of one proposal, and answer with the rows.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function split( $request ) {
		return $this->answer_rows(
			$this->arrange(
				'split',
				array(
					array(
						'proposal_id' => (string) $request['uuid'],
						'revision'    => $request->get_param( 'revision' ),
					),
				)
			)
		);
	}

	/**
	 * Refuse to change the works of a source that is being removed.
	 *
	 * What is not in the list, or is not a proposal, is left to the action to answer.
	 *
	 * @param mixed[] $proposal_ids Proposal uuids of the request.
	 * @param mixed   $source_id    Source uuid of a request for all of one source, or null.
	 * @return WP_Error|null
	 */
	private function refuse_removed( array $proposal_ids, $source_id = null ): ?WP_Error {
		$sources = is_string( $source_id ) ? array( $source_id ) : array();
		if ( $proposal_ids ) {
			$read    = $this->review_store()->read(
				array(
					'schema_version' => 1,
					'proposal_ids'   => $proposal_ids,
				)
			);
			$sources = 'ok' === $read['state'] ? array_column( $read['rows'], 'source_id' ) : array();
		}
		return $this->service()->any_removing( $sources ) ? $this->refusal( array( 'reason_code' => 'being_removed' ) ) : null;
	}

	/**
	 * Answer with changed rows in the list's form.
	 *
	 * @param list<array<string,mixed>>|WP_Error $rows Rows as the screen gets them.
	 * @return WP_REST_Response|WP_Error
	 */
	private function answer_rows( $rows ) {
		return $rows instanceof WP_Error ? $rows : new WP_REST_Response( array( 'rows' => $rows ), 200 );
	}

	/**
	 * Merge or split, and read what came out.
	 *
	 * @param string $action merge or split.
	 * @param mixed  $rows   Rows as the store takes them.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private function arrange( string $action, $rows ) {
		$not_ready = $this->not_ready();
		$not_ready = $not_ready ?? $this->refuse_removed( is_array( $rows ) ? array_column( $rows, 'proposal_id' ) : array() );
		if ( null !== $not_ready ) {
			return $not_ready;
		}
		$result = $this->proposal_store()->arrange(
			array(
				'schema_version' => 1,
				'action'         => $action,
				'actor'          => (int) get_current_user_id(),
				'rows'           => $rows,
			),
			$this->matcher(),
			$this->enricher()
		);
		return 'ok' === $result['state'] ? $this->saved_rows( $result['proposal_ids'] ) : $this->refusal( $result );
	}

	/**
	 * Read what was just written. A failure here is not one of the write, and says so.
	 *
	 * @param string[] $proposal_ids Proposal uuids.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private function saved_rows( array $proposal_ids ) {
		$rows = $this->rows_of( $proposal_ids );
		return $rows instanceof WP_Error ? $this->refusal( array( 'reason_code' => 'saved_not_read' ) ) : $rows;
	}

	/**
	 * Read some proposals as the screen gets them.
	 *
	 * @param string[] $proposal_ids Proposal uuids.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private function rows_of( array $proposal_ids ) {
		$rows = array();
		foreach ( array_chunk( $proposal_ids, Free_Library_Source_Review_Store::MAX_PAGE_SIZE ) as $ids ) {
			$result = $this->review_store()->read(
				array(
					'schema_version' => 1,
					'proposal_ids'   => $ids,
				)
			);
			$shown  = 'ok' === $result['state'] ? $this->shown( $result['rows'] ) : $this->refusal( $result );
			if ( $shown instanceof WP_Error ) {
				return $shown;
			}
			$rows = array_merge( $rows, $shown );
		}
		return $rows;
	}

	/**
	 * Turn stored rows into the screen's: edits applied, matched again, and
	 * nothing of an item that the person may not see.
	 *
	 * @param list<array<string,mixed>> $stored Rows of the review store.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private function shown( array $stored ) {
		if ( ! $stored ) {
			return array();
		}
		$works   = array_map(
			static function ( array $row ): array {
				$payload = $row['payload'];
				$fields  = array_merge( $payload['fields'], $payload['edits'] ?? array() );
				// An edited ISBN is one text, where the files may state several.
				$fields['isbn'] = array_values( array_filter( (array) ( $fields['isbn'] ?? array() ) ) );
				return array(
					'fields'     => $fields,
					'file_title' => $payload['file_title'],
				);
			},
			$stored
		);
		$matches = array();
		if ( Free_Library_Own_Works::are_kept() ) {
			$groups = array();
			foreach ( $stored as $index => $row ) {
				$owner            = Free_Library_Source_Owners::of( (string) $row['source_id'] );
				$groups[ $owner ][] = $index;
			}
			foreach ( $groups as $owner => $indexes ) {
				$found = $this->matcher()->match( array_intersect_key( $works, array_flip( $indexes ) ), (int) $owner );
				if ( null === $found ) {
					return $this->refusal( array( 'reason_code' => 'transient_failure' ) );
				}
				$matches += $found;
			}
		} else {
			$matches = $this->matcher()->match( $works );
			if ( null === $matches ) {
				return $this->refusal( array( 'reason_code' => 'transient_failure' ) );
			}
		}
		$sources = array_column( $stored, 'source_id' );
		foreach ( $stored as $row ) {
			$sources[] = $row['original']['source_id'] ?? $row['source_id'];
		}
		$places = $this->service()->places( $sources );
		$agents = $this->checks()?->made_by_agent( $stored ) ?? array();
		$rows   = array();
		foreach ( $stored as $index => $row ) {
			$payload = $row['payload'];
			$fields  = $works[ $index ]['fields'];
			$edits   = $payload['edits'] ?? array();
			$text    = static function ( string $key ) use ( $fields ): ?string {
				$value = (string) ( $fields[ $key ] ?? '' );
				return '' === $value ? null : $value;
			};
			$linked  = 'new_version' === $row['kind'] ? (int) $payload['item_id'] : 0;
			$found   = array();
			foreach ( $matches[ $index ] as $match ) {
				$item = $match['item_id'] === $linked ? null : $this->seen( $match['item_id'] );
				if ( $item ) {
					$found[] = $item + array( 'reason' => $match['reason'] );
				}
			}
			$rows[] = array(
				'id'                   => $row['proposal_id'],
				'revision'             => $row['revision'],
				'state'                => $row['state'],
				'kind'                 => $row['kind'],
				'source'               => array(
					'id'    => $row['source_id'],
					'label' => $places[ $row['source_id'] ]['label'],
				),
				'folder'               => self::within( $payload['folder'], $places[ $row['source_id'] ]['folder'] ),
				'title'                => $fields['title'],
				'title_from_file_name' => ! isset( $edits['title'] ) && 'file_name' === ( $payload['origins']['title'] ?? null ),
				'file_title'           => $payload['file_title'],
				'authors'              => array_column( $fields['authors'] ?? array(), 'name' ),
				'contributors'         => $fields['contributors'] ?? array(),
				'tags'                 => $fields['tags'] ?? array(),
				'published'            => $text( 'published' ),
				'language'             => $text( 'language' ),
				'isbn'                 => $fields['isbn'][0] ?? null,
				'doi'                  => $text( 'doi' ),
				'item_type'            => array_key_exists( 'item_type', $edits ) ? $text( 'item_type' ) : $payload['item_type'],
				'publisher'            => $text( 'publisher' ),
				'series'               => $text( 'series' ),
				'series_index'         => $text( 'series_index' ),
				'container'            => $text( 'container' ),
				'volume'               => $text( 'volume' ),
				'issue'                => $text( 'issue' ),
				'pages'                => $text( 'pages' ),
				'edition'              => $text( 'edition' ),
				'place'                => $text( 'place' ),
				// Only the work of a catalogue file has a record number.
				'imported'             => isset( $payload['record'] ),
				'edited'               => array_keys( $edits ),
				// What an agent's check left for a person: the values before its corrections, or its doubt.
				'checked'              => isset( $agents[ $row['proposal_id'] ] ) ? array_diff_key( $agents[ $row['proposal_id'] ], array( 'fields' => true ) ) : null,
				// Which values an online lookup gave, so that the screen can say so.
				'looked_up'            => array_values( array_diff( array_keys( $payload['origins'] ?? array(), 'lookup', true ), array_keys( $edits ) ) ),
				'files'                => array_map(
					static function ( array $file ): array {
						return array(
							'name'       => $file['name'],
							'format'     => $file['format'],
							'size_bytes' => $file['size_bytes'],
							'problem'    => $file['reason_code'],
							// How long a recording is.
							'seconds'    => $file['seconds'] ?? null,
						);
					},
					$payload['files']
				),
				'cover'                => ! empty( $payload['cover'] ),
				'matches'              => $found,
				'version_of'           => $linked ? $this->seen( $linked ) : null,
				'copy_of'              => $this->original( $payload['duplicate_of'] ?? null, $row, $places ),
				'needs_check'          => $payload['needs_check'],
				'ignored'              => true === ( $payload['ignored'] ?? null ),
				'draft'                => $this->draft( $row ),
				'returned'             => $this->returned( $row ),
			);
		}
		return $rows;
	}

	/**
	 * Where the draft of an accepted work stands.
	 *
	 * @param array<string,mixed> $row Stored row.
	 * @return array{state:string,item:array<string,mixed>|null,attached:bool}|null Null unless the work was accepted.
	 */
	private function draft( array $row ): ?array {
		if ( 'accepted' === $row['state'] ) {
			return array(
				'state'    => 'creating',
				'item'     => null,
				'attached' => false,
			);
		}
		if ( 'applied' !== $row['state'] || null === $row['reservation'] ) {
			return null;
		}
		$item_id = $row['reservation']['item_id'];
		$seen    = $item_id ? $this->seen_to_edit( $item_id ) : null;
		$state   = 'withdrawing' === $row['reservation']['state'] ? 'taking_back' : 'made';
		return array(
			'state'    => null === $seen ? 'gone' : $state,
			'item'     => $seen,
			// The item was there before, and only got the files.
			'attached' => isset( $row['reservation']['progress']['target_item_id'] ),
		);
	}

	/**
	 * Why something that was asked for did not happen, while that still matters.
	 *
	 * @param array<string,mixed> $row Stored row.
	 */
	private function returned( array $row ): ?string {
		$reason = $row['reservation']['progress']['reason'] ?? null;
		if ( 'not_published' === $reason ) {
			$item = $this->seen_to_edit( (int) $row['reservation']['item_id'] );
			// Somebody has published it since.
			return 'draft' === ( $item['status'] ?? null ) ? $reason : null;
		}
		return $reason;
	}

	/**
	 * Say what a copy is a copy of.
	 *
	 * @param array<string,mixed>|null                             $duplicate_of The payload's account of the original.
	 * @param array<string,mixed>                                  $row          Stored row of the copy, with its `original`.
	 * @param array<string,array{label:string|null,folder:string}> $places Sources by uuid.
	 * @return array<string,mixed>|null
	 */
	private function original( ?array $duplicate_of, array $row, array $places ): ?array {
		if ( null === $duplicate_of ) {
			return null;
		}
		if ( null !== $duplicate_of['item_id'] ) {
			$item = $this->seen( (int) $duplicate_of['item_id'] );
			return $item ? array( 'item' => $item ) : null;
		}
		if ( null === $row['original'] ) {
			return null;
		}
		$locator = $row['original']['path'];
		$slash   = strrpos( $locator, '/' );
		$file    = array(
			'name'   => false === $slash ? $locator : substr( $locator, $slash + 1 ),
			'folder' => self::within( false === $slash ? '' : substr( $locator, 0, $slash ), $places[ $row['original']['source_id'] ]['folder'] ),
		);
		if ( $row['original']['source_id'] !== $row['source_id'] ) {
			$file['source'] = $places[ $row['original']['source_id'] ]['label'];
		}
		return $file;
	}

	/**
	 * Bring an image down to a width, as WebP where the server writes it. A
	 * server that cannot resize sends a small original.
	 *
	 * @param array<string,mixed> $cover   Image as the cover service reads it.
	 * @param int                 $width   Widest sent.
	 * @param int                 $largest Largest original sent as it is.
	 * @return array{bytes:string,mime:string}|null Null when there is nothing small enough to send.
	 */
	private static function small_image( array $cover, int $width, int $largest ): ?array {
		$original = strlen( $cover['bytes'] ) < $largest ? array(
			'bytes' => $cover['bytes'],
			'mime'  => $cover['mime'],
		) : null;
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			return $original;
		}
		// The editor works on files; both are gone before the answer is sent.
		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- Private temporary files of this request.
		$source = @tempnam( sys_get_temp_dir(), 'free-library-cover-' );
		if ( false === $source ) {
			return $original;
		}
		$saved = null;
		try {
			if ( strlen( $cover['bytes'] ) !== @file_put_contents( $source, $cover['bytes'] ) ) {
				return $original;
			}
			$editor = wp_get_image_editor( $source, array( 'mime_type' => $cover['mime'] ) );
			if ( is_wp_error( $editor ) || ( $cover['width'] > $width && is_wp_error( $editor->resize( $width, null ) ) ) ) {
				return $original;
			}
			$mime  = $editor->supports_mime_type( 'image/webp' ) ? 'image/webp' : 'image/jpeg';
			$saved = $editor->save( $source . ( 'image/webp' === $mime ? '.webp' : '.jpg' ), $mime );
			if ( is_wp_error( $saved ) ) {
				return $original;
			}
			$bytes = @file_get_contents( $saved['path'] );
			return is_string( $bytes ) && '' !== $bytes ? array(
				'bytes' => $bytes,
				'mime'  => $saved['mime-type'],
			) : $original;
		} finally {
			@unlink( $source );
			if ( is_array( $saved ) ) {
				@unlink( $saved['path'] );
			}
		}
		// phpcs:enable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
	}

	/**
	 * Rename the rows of a request as the stores take them. Anything else is left for them to refuse.
	 *
	 * @param mixed $rows Raw rows with id and revision.
	 * @return mixed
	 */
	private static function store_rows( $rows ) {
		if ( ! is_array( $rows ) ) {
			return $rows;
		}
		return array_map(
			static function ( $row ) {
				return is_array( $row ) ? array(
					'proposal_id' => $row['id'] ?? null,
					'revision'    => $row['revision'] ?? null,
				) : $row;
			},
			array_values( $rows )
		);
	}

	/**
	 * A whole number from a query string, or zero, which the store refuses.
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
		switch ( $code ) {
			case 'invalid_request':
				$status  = 400;
				$message = __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' );
				break;
			case 'invalid_isbn':
				$status  = 400;
				$message = __( 'This is not a valid ISBN. Check its digits.', 'free-library' );
				break;
			case 'invalid_doi':
				$status  = 400;
				$message = __( 'This is not a valid DOI. It starts with 10. and has a slash.', 'free-library' );
				break;
			case 'payload_too_large':
				$status  = 400;
				$message = __( 'This is too much text for one work. Shorten it.', 'free-library' );
				break;
			case 'forbidden':
				$status  = 403;
				$message = __( 'You do not have permission to manage sources.', 'free-library' );
				break;
			case 'cannot_create':
				$status  = 403;
				$message = __( 'You do not have permission to create items.', 'free-library' );
				break;
			case 'cannot_edit':
				$status  = 403;
				$message = __( 'You do not have permission to add files to this item. Choose an item that you may edit.', 'free-library' );
				break;
			case 'not_found':
				$status  = 404;
				$message = __( 'This is no longer in the list. Reload the page.', 'free-library' );
				break;
			case 'state_conflict':
			case 'folder_changed':
				$status  = 409;
				$message = __( 'This changed while you were looking. Reload the page and try again.', 'free-library' );
				break;
			case 'folder_waiting':
				$status  = 409;
				$message = __( 'The files of this folder are being read. Try again when the scan has finished.', 'free-library' );
				break;
			case 'not_possible':
				$status  = 409;
				$message = __( 'These cannot be put together or separated. Put together works of one folder, separate a work with several files, and leave new versions as they are.', 'free-library' );
				break;
			case 'being_removed':
				$status  = 409;
				$message = __( 'This source is being removed.', 'free-library' );
				break;
			case 'saved_not_read':
				$message = __( 'This is saved, but the list could not be read again. Reload the page.', 'free-library' );
				break;
			case 'not_ready':
				$message = __( 'The source tables are not ready. Set up sources first.', 'free-library' );
				break;
		}
		return new WP_Error( 'source_' . $code, $message, array( 'status' => $status ) );
	}

	/** The source service. */
	private function service(): Free_Library_Source_Service {
		$this->ports['service'] ??= new Free_Library_Source_Service();
		return $this->ports['service'];
	}

	/** The store of what a person reads and decides. */
	private function review_store(): object {
		$this->ports['review_store'] ??= Free_Library_Source_Composition::review_store();
		return $this->ports['review_store'];
	}

	/** The store of the proposals themselves. */
	private function proposal_store(): object {
		$this->ports['proposal_store'] ??= Free_Library_Source_Composition::proposal_store();
		return $this->ports['proposal_store'];
	}

	/** Fills the works of an arrangement from the lookups, as matching does. */
	private function enricher(): ?callable {
		$this->ports['lookup_store'] ??= Free_Library_Source_Composition::lookup_store();
		$store                         = $this->ports['lookup_store'];
		return null === $store ? null : array( $store, 'enrich' );
	}

	/** Check runs, or null where there is no database to keep them. */
	private function checks(): ?object {
		if ( ! array_key_exists( 'checks', $this->ports ) ) {
			$this->ports['checks'] = Free_Library_Source_Composition::checks();
		}
		return $this->ports['checks'];
	}

	/** The reader of proposed covers. */
	private function covers(): object {
		$this->ports['covers'] ??= Free_Library_Source_Composition::cover_service();
		return $this->ports['covers'];
	}

	/** The catalogue matcher. */
	private function matcher(): object {
		global $wpdb;
		$this->ports['matcher'] ??= new Free_Library_Catalogue_Work_Matcher( $wpdb, $wpdb->prefix );
		return $this->ports['matcher'];
	}
}

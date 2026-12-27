<?php
/**
 * The MCP tool for share links.
 *
 * Everything here is transport: each action becomes one call of a REST route,
 * and the routes decide. The token of a new link is answered once, inside the
 * address that is given to the person.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Definition, routing and answers of library_share_links. */
final class Free_Library_MCP_Share_Tools {

	const LINKS = 'library_share_links';

	/** Per action: method, required arguments, optional arguments. */
	private const ACTIONS = array(
		'list'        => array( 'GET', array(), array( 'type', 'id', 'page', 'state' ) ),
		'create'      => array( 'POST', array( 'type', 'id' ), array( 'name', 'ends_on' ) ),
		'end'         => array( 'DELETE', array( 'link' ), array() ),
		'end_earlier' => array( 'DELETE', array( 'type', 'id' ), array() ),
	);

	/**
	 * Whether a name is this tool.
	 *
	 * @param string $tool Tool name.
	 */
	public static function handles( string $tool ): bool {
		return self::LINKS === $tool;
	}

	/**
	 * The tool definition.
	 *
	 * @param array<array-key,mixed> $meta Metadata of a tool that changes something.
	 * @return array<string,mixed>
	 */
	public static function definition( array $meta ): array {
		return array(
			'name'        => self::LINKS,
			'title'       => 'Share by link',
			'description' => 'Lend a published item, a collection or your own bookmark list (id is then your user id) to someone without an account, by a link of its own that can be ended. list: the links of one object (type and id), or all you may see (page, state=open). create: ends_on is the last day, YYYY-MM-DD, tomorrow or later; left out it lasts a month, null never ends. The answer gives url once; give it to the person who asked and nowhere else. end: link is its id from list. end_earlier: removes an older link without end. Create or end only when asked. dry_run previews a change.',
			'inputSchema' => array(
				'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'action'  => array(
						'type' => 'string',
						'enum' => array_keys( self::ACTIONS ),
					),
					'type'    => array(
						'type' => 'string',
						'enum' => array( 'item', 'collection', 'list' ),
					),
					'id'      => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'name'    => array(
						'type'        => 'string',
						'description' => 'What the link is for or who it is for.',
					),
					'ends_on' => array( 'type' => array( 'string', 'null' ) ),
					'link'    => array(
						'type'    => 'string',
						'pattern' => '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$',
					),
					'page'    => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'state'   => array(
						'type' => 'string',
						'enum' => array( 'open' ),
					),
					'dry_run' => array( 'type' => 'boolean' ),
				),
				'required'             => array( 'action' ),
			),
			'annotations' => array(
				'title'           => 'Share by link',
				'readOnlyHint'    => false,
				'destructiveHint' => true,
				'idempotentHint'  => false,
				'openWorldHint'   => false,
			),
			'_meta'       => $meta,
		);
	}

	/**
	 * The REST call of one tool call. A preview of a change answers with `instead`.
	 *
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @param string                 $base      REST namespace with its leading slash.
	 * @return array<string,mixed>|WP_Error `method`, `path`, `params`, `data`, `answer`.
	 */
	public static function resolve( array $arguments, string $base ) {
		$action = is_string( $arguments['action'] ?? null ) ? $arguments['action'] : '';
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			return self::refused( self::LINKS . ' needs a supported action.' );
		}
		$problem = self::problem( $action, $arguments );
		if ( null !== $problem ) {
			return self::refused( self::LINKS . ' ' . $action . $problem );
		}
		$method = self::ACTIONS[ $action ][0];
		$values = array_diff_key(
			$arguments,
			array(
				'action'  => true,
				'dry_run' => true,
			)
		);
		$path   = $base . '/share-links';
		if ( 'end' === $action ) {
			$path  .= '/' . $values['link'];
			$values = array();
		} elseif ( 'end_earlier' === $action ) {
			$path .= '/earlier';
		}
		$query     = 'POST' !== $method;
		$operation = array(
			'method' => $method,
			'path'   => $path,
			'params' => $query ? $values : array(),
			'data'   => $query ? array() : $values,
			'answer' => 'create' === $action ? array( self::class, 'created' ) : array( self::class, 'plain' ),
		);
		if ( 'list' !== $action ) {
			$operation['instead'] = self::preview( $action, $arguments, $base );
		}
		return $operation;
	}

	/**
	 * The answer of `create`: the link and its address, which holds the token.
	 *
	 * @param mixed $data Reply of the route.
	 * @return array<string,mixed>
	 */
	public static function created( $data ): array {
		$data = (array) $data;
		return array(
			'link' => $data['link'] ?? null,
			'url'  => $data['url'] ?? null,
		);
	}

	/**
	 * Every other answer, without anything that could hold a token.
	 *
	 * @param mixed $data Reply of a route.
	 * @return mixed
	 */
	public static function plain( $data ) {
		return is_array( $data ) ? array_diff_key(
			$data,
			array(
				'token' => true,
				'url'   => true,
			)
		) : $data;
	}

	/**
	 * The read that stands in for a change in a preview.
	 *
	 * @param string                 $action    Changing action.
	 * @param array<array-key,mixed> $arguments Checked arguments.
	 * @param string                 $base      REST namespace with its leading slash.
	 * @return array<string,mixed>
	 */
	private static function preview( string $action, array $arguments, string $base ): array {
		if ( 'end' === $action ) {
			$uuid = (string) $arguments['link'];
			return array(
				'method' => 'GET',
				'path'   => $base . '/share-links',
				'params' => array( 'state' => 'open' ),
				'data'   => array(),
				'answer' => static function () use ( $uuid ) {
					$row = Free_Library_Share_Links::instance()->seen( get_current_user_id(), $uuid );
					if ( is_wp_error( $row ) && 'share_link_unavailable' === $row->get_error_code() ) {
						return $row;
					}
					return array(
						'would_end' => ! is_wp_error( $row ) && null === $row->ended_at,
						'found'     => ! is_wp_error( $row ),
					);
				},
			);
		}
		return array(
			'method' => 'GET',
			'path'   => $base . '/share-links',
			'params' => array(
				'type' => $arguments['type'],
				'id'   => $arguments['id'],
			),
			'data'   => array(),
			'answer' => static function ( $data ) use ( $action, $arguments ) {
				$data = (array) $data;
				if ( 'create' === $action ) {
					$wrong = null === Free_Library_Shared_Page::url()
						? Free_Library_Share_Links::error( 'no_page' )
						: Free_Library_Share_Links::instance()->wrong_entry( (string) ( $arguments['name'] ?? '' ), $arguments['ends_on'] ?? null );
					if ( null !== $wrong ) {
						return $wrong;
					}
				}
				return 'create' === $action
					? array(
						'would_create' => (bool) ( $data['may_create'] ?? false ),
						'visible'      => $data['visible'] ?? null,
					)
					: array( 'would_end' => (bool) ( $data['earlier'] ?? false ) );
			},
		);
	}

	/**
	 * What is wrong with the arguments, or null.
	 *
	 * @param string                 $action    Known action.
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 */
	private static function problem( string $action, array $arguments ): ?string {
		list( , $required, $optional ) = self::ACTIONS[ $action ];
		foreach ( $required as $name ) {
			if ( ! array_key_exists( $name, $arguments ) ) {
				return ' needs ' . $name . '.';
			}
		}
		$unknown = array_diff( array_map( 'strval', array_keys( $arguments ) ), $required, $optional, array( 'action', 'dry_run' ) );
		if ( $unknown ) {
			return ' does not take: ' . implode( ', ', $unknown ) . '.';
		}
		if ( 'list' === $action && array_key_exists( 'type', $arguments ) !== array_key_exists( 'id', $arguments ) ) {
			return ' needs type and id together.';
		}
		$properties = self::definition( array() )['inputSchema']['properties'];
		foreach ( array_diff_key( $arguments, array( 'action' => true ) ) as $name => $value ) {
			$schema = $properties[ $name ];
			$types  = (array) $schema['type'];
			$type   = null === $value ? 'null' : ( is_int( $value ) ? 'integer' : ( is_bool( $value ) ? 'boolean' : ( is_string( $value ) ? 'string' : 'other' ) ) );
			if ( ! in_array( $type, $types, true )
				|| ( isset( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) )
				|| ( isset( $schema['pattern'] ) && 1 !== preg_match( '~' . $schema['pattern'] . '~D', (string) $value ) )
				|| ( isset( $schema['minimum'] ) && $value < $schema['minimum'] ) ) {
				return ': ' . $name . ' is not an accepted value.';
			}
		}
		return null;
	}

	/**
	 * A refusal in the server's form.
	 *
	 * @param string $message What is wrong.
	 */
	private static function refused( string $message ): WP_Error {
		return new WP_Error( 'free_library_mcp_invalid_arguments', $message, array( 'status' => 400 ) );
	}
}

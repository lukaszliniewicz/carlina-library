<?php
/**
 * The MCP tool for invitations.
 *
 * Everything here is transport: each action becomes one call of a REST route,
 * and the routes decide. The token of a new invitation is answered once, inside
 * the address that is given to the person.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Definition, routing and answers of library_invitations. */
final class Free_Library_MCP_Invitation_Tools {

	const INVITATIONS = 'library_invitations';

	/** Per action: method, required arguments, optional arguments. */
	private const ACTIONS = array(
		'list'   => array( 'GET', array(), array( 'page', 'per_page' ) ),
		'create' => array( 'POST', array( 'name', 'role' ), array( 'email', 'reach' ) ),
		'end'    => array( 'DELETE', array( 'invitation' ), array() ),
	);

	/**
	 * Whether a name is this tool.
	 *
	 * @param string $tool Tool name.
	 */
	public static function handles( string $tool ): bool {
		return self::INVITATIONS === $tool;
	}

	/**
	 * Whether the tool exists for this person: invitations are on and they are
	 * an administrator.
	 *
	 * @param int $actor Account.
	 */
	public static function available( int $actor ): bool {
		return class_exists( 'Free_Library_Invitations', false ) && Free_Library_Invitations::on() && Free_Library_Invitations::may_invite( $actor );
	}

	/**
	 * The tool definition.
	 *
	 * @param array<array-key,mixed> $meta Metadata of a tool that changes something.
	 * @return array<string,mixed>
	 */
	public static function definition( array $meta ): array {
		$numbers = array(
			'type'  => 'array',
			'items' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		return array(
			'name'        => self::INVITATIONS,
			'title'       => 'Invite people',
			'description' => 'Let somebody make an account in this library with a link that works once, within seven days. list: all invitations (page, per_page). create: name is who it is for; role is subscriber (Reader), contributor (Contributor) or editor (Librarian); with email it is also sent there, and mail says whether that worked; the account sees the whole library, or with reach only these collections and categories, everything beneath them and what was shared with it by name (not for editor). The answer gives url once: it goes to the person who asked for it and to nobody else. end: invitation is its id from list. Create or end only when asked. dry_run previews a change.',
			'inputSchema' => array(
				'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'action'     => array(
						'type' => 'string',
						'enum' => array_keys( self::ACTIONS ),
					),
					'name'       => array(
						'type'        => 'string',
						'description' => 'Who the invitation is for, up to 100 characters.',
					),
					'role'       => array(
						'type' => 'string',
						'enum' => array( 'subscriber', 'contributor', 'editor' ),
					),
					'email'      => array( 'type' => 'string' ),
					'reach'      => array(
						'type'                 => 'object',
						'description'          => 'Ids of the collections and categories the account is limited to.',
						'additionalProperties' => false,
						'properties'           => array(
							'collections' => $numbers,
							'categories'  => $numbers,
						),
						'required'             => array( 'collections', 'categories' ),
					),
					'invitation' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'page'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'per_page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'dry_run'    => array( 'type' => 'boolean' ),
				),
				'required'             => array( 'action' ),
			),
			'annotations' => array(
				'title'           => 'Invite people',
				'readOnlyHint'    => false,
				'destructiveHint' => true,
				'idempotentHint'  => false,
				'openWorldHint'   => true,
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
			return self::refused( self::INVITATIONS . ' needs a supported action.' );
		}
		$problem = self::problem( $action, $arguments );
		if ( null !== $problem ) {
			return self::refused( self::INVITATIONS . ' ' . $action . $problem );
		}
		$method = self::ACTIONS[ $action ][0];
		$values = array_diff_key(
			$arguments,
			array(
				'action'  => true,
				'dry_run' => true,
			)
		);
		$path   = $base . '/invitations';
		if ( 'end' === $action ) {
			$path  .= '/' . $values['invitation'];
			$values = array();
		}
		$operation = array(
			'method' => $method,
			'path'   => $path,
			'params' => 'GET' === $method ? $values : array(),
			'data'   => 'POST' === $method ? $values : array(),
			'answer' => 'create' === $action ? array( self::class, 'created' ) : array( self::class, 'plain' ),
		);
		if ( 'list' !== $action ) {
			$operation['instead'] = self::preview( $action, $arguments, $base );
		}
		return $operation;
	}

	/**
	 * The answer of `create`: the invitation and its address, which holds the token.
	 *
	 * @param mixed $data Reply of the route.
	 * @return mixed
	 */
	public static function created( $data ) {
		$data = (array) $data;
		return array(
			'invitation' => self::plain( $data ),
			'url'        => $data['url'] ?? null,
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
		$id = (int) ( $arguments['invitation'] ?? 0 );
		return array(
			'method' => 'GET',
			'path'   => $base . '/invitations',
			'params' => array( 'per_page' => 1 ),
			'data'   => array(),
			// The read has asked who may; this only says what would come of it.
			'answer' => static function ( $data ) use ( $action, $id, $arguments ): array|WP_Error {
				if ( 'create' === $action ) {
					$checked = Free_Library_Invitations::checked( get_current_user_id(), (string) $arguments['name'], (string) $arguments['role'], (string) ( $arguments['email'] ?? '' ), $arguments['reach'] ?? null );
					return is_wp_error( $checked ) ? $checked : array(
						'would_create' => true,
						'mail_works'   => ( (array) $data )['mail_works'] ?? null,
					);
				}
				$row = Free_Library_Invitations::row( $id );
				return is_wp_error( $row ) ? $row : array(
					'would_end' => null !== $row && null === $row->used_at && null === $row->ended_at,
					'found'     => null !== $row,
				);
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
		$properties = self::definition( array() )['inputSchema']['properties'];
		foreach ( array_diff_key( $arguments, array( 'action' => true ) ) as $name => $value ) {
			$schema = $properties[ $name ];
			$type   = is_int( $value ) ? 'integer' : ( is_bool( $value ) ? 'boolean' : ( is_string( $value ) ? 'string' : ( null !== Free_Library_Account_Reach::shaped( $value ) ? 'object' : 'other' ) ) );
			if ( $type !== $schema['type']
				|| ( isset( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) )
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

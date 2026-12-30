<?php
/**
 * The MCP tool for the setup of a new library.
 *
 * Everything here is transport: each action becomes one call of a REST route,
 * and the setup routine behind it decides.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Definition, routing and answers of library_setup. */
final class Free_Library_MCP_Setup_Tools {

	const SETUP = 'library_setup';

	/** What an agent does after a finished setup. */
	const NEXT = 'Connect the books with library_sources.';

	/**
	 * Whether a name is this tool.
	 *
	 * @param string $tool Tool name.
	 */
	public static function handles( string $tool ): bool {
		return self::SETUP === $tool;
	}

	/**
	 * Why the tool does not exist for this person, or null: it is for
	 * administrators while the setup is open or begun.
	 *
	 * @param int $actor Account.
	 */
	public static function refusal( int $actor ): ?WP_Error {
		if ( ! class_exists( 'Free_Library_Setup_Run', false ) || $actor < 1 || get_current_user_id() !== $actor ) {
			return new WP_Error( 'free_library_setup_forbidden', 'The setup is not available to you.', array( 'status' => 403 ) );
		}
		return Free_Library_Setup_Run::refusal();
	}

	/**
	 * Whether the tool is listed for this person.
	 *
	 * @param int $actor Account.
	 */
	public static function available( int $actor ): bool {
		return null === self::refusal( $actor );
	}

	/**
	 * The tool definition.
	 *
	 * @param array<array-key,mixed> $meta Metadata of a tool that changes something.
	 * @return array<string,mixed>
	 */
	public static function definition( array $meta ): array {
		return array(
			'name'        => self::SETUP,
			'title'       => 'Set up the library',
			'description' => 'Set a new library up in one go. status: where the setup stands, with the choices: types, pages that show the catalogue and roles. run: type and name; summary (needed for personal_publisher and organization_library); audience (needed for private_circle and organization_library, not taken for the others); page is "new" or a page number; roles maps assignment to role slug. What is left out gets the suggested value. dry_run shows the completed answers and writes nothing. Run only when asked. A run that broke off goes on when repeated with the same type. A finished library is never set up again.',
			'inputSchema' => array(
				'$schema'              => 'https://json-schema.org/draft/2020-12/schema',
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'action'   => array(
						'type' => 'string',
						'enum' => array( 'status', 'run' ),
					),
					'type'     => array(
						'type' => 'string',
						'enum' => array( 'personal_vault', 'private_circle', 'family_library', 'personal_publisher', 'organization_library' ),
					),
					'name'     => array(
						'type'        => 'string',
						'description' => 'Name of the library, up to 190 characters of plain text.',
					),
					'summary'  => array(
						'type'        => 'string',
						'description' => 'One sentence about it.',
					),
					'audience' => array(
						'type' => 'string',
						'enum' => array( 'everyone', 'readers_sign_in', 'members' ),
					),
					'page'     => array(
						'type'        => array( 'string', 'integer' ),
						'description' => '"new" or the number of a page.',
					),
					'roles'    => array(
						'type'                 => 'object',
						'additionalProperties' => array( 'type' => 'string' ),
					),
					'dry_run'  => array( 'type' => 'boolean' ),
				),
				'required'             => array( 'action' ),
			),
			'annotations' => array(
				'title'           => 'Set up the library',
				'readOnlyHint'    => false,
				'destructiveHint' => true,
				'idempotentHint'  => false,
				'openWorldHint'   => false,
			),
			'_meta'       => $meta,
		);
	}

	/**
	 * The REST call of one tool call. A preview of a run answers with `instead`.
	 *
	 * @param array<array-key,mixed> $arguments Tool arguments.
	 * @param string                 $base      REST namespace with its leading slash.
	 * @return array<string,mixed>|WP_Error `method`, `path`, `params`, `data`, `answer`.
	 */
	public static function resolve( array $arguments, string $base ) {
		$action = $arguments['action'] ?? null;
		if ( 'status' !== $action && 'run' !== $action ) {
			return self::refused( self::SETUP . ' needs a supported action.' );
		}
		$values  = array_diff_key(
			$arguments,
			array(
				'action'  => true,
				'dry_run' => true,
			)
		);
		$taken   = 'run' === $action ? Free_Library_Setup_Run::FIELDS : array();
		$unknown = array_diff( array_map( 'strval', array_keys( $values ) ), $taken );
		if ( $unknown ) {
			return self::refused( self::SETUP . ' ' . $action . ' does not take: ' . implode( ', ', $unknown ) . '.' );
		}
		$read = array(
			'method' => 'GET',
			'path'   => $base . '/setup/run',
			'params' => array(),
			'data'   => array(),
			'answer' => array( self::class, 'answer' ),
		);
		if ( 'status' === $action ) {
			return $read;
		}
		return array(
			'method'  => 'POST',
			'data'    => $values,
			// A preview reads, then says what a run would do or why it would be refused.
			'instead' => array(
				'answer' => static fn() => Free_Library_Setup_Run::check( $values, get_current_user_id() ),
			) + $read,
		) + $read;
	}

	/**
	 * The reply of a route; a finished setup also says what comes next.
	 *
	 * @param mixed $data Reply of the route.
	 * @return mixed
	 */
	public static function answer( $data ) {
		if ( is_array( $data ) && 'finished' === ( $data['status'] ?? null ) ) {
			$data['next'] = self::NEXT;
		}
		return $data;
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

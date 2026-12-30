<?php
/**
 * WP-CLI command for the setup in one go.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Set a new library up.
 */
final class Free_Library_Setup_CLI {
	/**
	 * Set a new library up in one go, or say where the setup stands.
	 *
	 * Only an administrator can run it, named with --user. It works while the
	 * setup is open, and goes on with a run of the same type that broke off. It
	 * never sets up a finished library again.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : personal_vault, private_circle, family_library, personal_publisher or organization_library. Without it the command says where the setup stands.
	 *
	 * [--name=<name>]
	 * : Name of the library.
	 *
	 * [--summary=<summary>]
	 * : One sentence about it. May be left out for personal_vault, private_circle and family_library.
	 *
	 * [--audience=<audience>]
	 * : everyone, readers_sign_in or members. Only for private_circle and organization_library, where it is needed.
	 *
	 * [--page=<page>]
	 * : "new" or the number of a page that shows the catalogue. Without it: the catalogue's page, else the first that shows it, else a new one.
	 *
	 * [--role=<assignment-and-role>...]
	 * : Who does what, as assignment:role, for example owner:administrator. Repeat it for each. Without it the suggested roles.
	 *
	 * [--dry-run]
	 * : Check the answers, show them completed and change nothing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library setup --type=personal_vault --name="My books"
	 *     wp --user=admin free-library setup --type=organization_library --name="Library" --summary="Our books." --audience=members --role=managers:editor
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ): void {
		$answers = array_diff_key( $assoc_args, array( 'dry-run' => true ) );
		if ( array() !== $args || array() !== array_diff( array_keys( $answers ), array( 'type', 'name', 'summary', 'audience', 'page', 'role' ) ) ) {
			WP_CLI::error( 'Usage: wp free-library setup [--type=<type> --name=<name> --summary=<summary> --audience=<audience> --page=<page> --role=<assignment:role> --dry-run] --user=<administrator>.' );
			return;
		}
		if ( ! array_key_exists( 'type', $assoc_args ) ) {
			if ( array() !== $assoc_args ) {
				WP_CLI::error( __( 'Say which kind of library it is with --type.', 'free-library' ) );
				return;
			}
			$this->show( Free_Library_Setup_Run::status() );
			return;
		}
		if ( array_key_exists( 'page', $answers ) && is_string( $answers['page'] ) && ctype_digit( $answers['page'] ) ) {
			$answers['page'] = (int) $answers['page'];
		}
		if ( array_key_exists( 'role', $answers ) ) {
			$roles = self::roles( $answers['role'] );
			if ( null === $roles ) {
				WP_CLI::error( __( 'Give each role as assignment:role, and each assignment once.', 'free-library' ) );
				return;
			}
			unset( $answers['role'] );
			$answers['roles'] = $roles;
		}
		if ( ! empty( $assoc_args['dry-run'] ) ) {
			$this->show( Free_Library_Setup_Run::check( $answers, get_current_user_id() ) );
			return;
		}
		if ( $this->show( Free_Library_Setup_Run::run( $answers, get_current_user_id() ) ) ) {
			WP_CLI::success( __( 'The library is set up.', 'free-library' ) );
		}
	}

	/**
	 * Print a reply, or end with exit status 1 and the reason.
	 *
	 * @param array<string,mixed>|WP_Error $reply Reply of the setup.
	 */
	private function show( array|WP_Error $reply ): bool {
		if ( is_wp_error( $reply ) ) {
			$data  = $reply->get_error_data();
			$field = is_array( $data ) && isset( $data['field'] ) ? (string) $data['field'] : '';
			$field = 'roles' === $field ? 'role' : $field;
			WP_CLI::error( ( '' === $field ? '' : "--{$field}: " ) . $reply->get_error_message() . ' (' . $reply->get_error_code() . ')' );
			return false;
		}
		unset( $reply['choices']['roles'] );
		WP_CLI::line( (string) wp_json_encode( $reply, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		return true;
	}

	/**
	 * Role by assignment. WP-CLI keeps only the last of a repeated option, so the
	 * others are read from the command line itself.
	 *
	 * @param mixed $last What WP-CLI passed on.
	 * @return array<string,string>|null
	 */
	private static function roles( $last ): ?array {
		$given = array();
		foreach ( (array) ( $GLOBALS['argv'] ?? array() ) as $argument ) {
			if ( is_string( $argument ) && str_starts_with( $argument, '--role=' ) ) {
				$given[] = substr( $argument, strlen( '--role=' ) );
			}
		}
		// Run from other code, the command line is somebody else's.
		if ( array() === $given || end( $given ) !== $last ) {
			$given = array( $last );
		}
		$roles = array();
		foreach ( $given as $pair ) {
			$parts = is_string( $pair ) ? explode( ':', $pair ) : array();
			if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] || isset( $roles[ $parts[0] ] ) ) {
				return null;
			}
			$roles[ $parts[0] ] = $parts[1];
		}
		return $roles;
	}
}

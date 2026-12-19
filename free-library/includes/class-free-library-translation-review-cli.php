<?php
/**
 * WP-CLI grant commands for the translation review contract (section 5).
 *
 * `wp free-library review grant|withdraw|grants|holders`, behaving as Site
 * Platform's review CLI does: `--user` names the acting account (WP-CLI sets
 * it as the current user), staff may give any scope, and an editor may give
 * only what their entry allows through `can_give()`.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Give, withdraw and list review roles without the workbench. */
final class Free_Library_Translation_Review_CLI {

	/**
	 * Give someone a role in a language.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login or email.
	 *
	 * --language=<tag>
	 * : Language tag, for example pl.
	 *
	 * --role=<role>
	 * : reviewer or editor.
	 *
	 * [--collection=<refs>]
	 * : Comma-separated qualifying collection refs such as collection.55.
	 *   Not with --item or --kind.
	 *
	 * [--item=<refs>]
	 * : Comma-separated item refs such as item.42 or course_item.7.
	 *   Not with --collection or --kind.
	 *
	 * [--kind=<kind>]
	 * : item or course_item. Not with --collection or --item.
	 *
	 * [--expires=<date>]
	 * : Last day of the role, YYYY-MM-DD, in the site's time zone.
	 *
	 * [--note=<text>]
	 * : A note kept with the role.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 */
	public function grant( $args, $assoc_args ): void {
		$actor = $this->actor();
		$user = $this->user( (string) ( $args[0] ?? '' ) );
		foreach ( array( 'language', 'role' ) as $required ) {
			if ( empty( $assoc_args[ $required ] ) ) {
				WP_CLI::error( 'Pass --' . $required . '.' );
			}
		}
		$scope_flags = array();
		foreach ( array( 'collection', 'item', 'kind' ) as $flag ) {
			if ( isset( $assoc_args[ $flag ] ) ) {
				$scope_flags[] = $flag;
			}
		}
		if ( count( $scope_flags ) > 1 ) {
			WP_CLI::error( 'Pass only one of --collection, --item and --kind.' );
		}
		$scope = array( 'owner' => 'library' );
		if ( isset( $assoc_args['kind'] ) ) {
			$kind = (string) $assoc_args['kind'];
			if ( ! isset( Free_Library_Translation_Review_Provider::KINDS[ $kind ] ) ) {
				WP_CLI::error( 'Unknown kind.' );
			}
			$scope['kind'] = $kind;
		} elseif ( isset( $assoc_args['collection'] ) ) {
			$refs = array_values( array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['collection'] ) ), static fn( string $ref ): bool => '' !== $ref ) );
			$qualifying = Free_Library_Translation_Review_Provider::qualifying_collections();
			foreach ( $refs as $ref ) {
				if ( 1 !== preg_match( '/^collection\.([1-9][0-9]*)$/D', $ref, $match ) || ! isset( $qualifying[ (int) $match[1] ] ) ) {
					WP_CLI::error( 'Collection ' . $ref . ' does not qualify for a within grant.' );
				}
			}
			$scope['refs'] = $refs;
		} elseif ( isset( $assoc_args['item'] ) ) {
			$refs = array_values( array_filter( array_map( 'trim', explode( ',', (string) $assoc_args['item'] ) ), static fn( string $ref ): bool => '' !== $ref ) );
			foreach ( $refs as $ref ) {
				if ( null === Free_Library_Translation_Review_Provider::parse_ref( $ref ) ) {
					WP_CLI::error( 'Ref ' . $ref . ' is not a Library item ref.' );
				}
			}
			$scope['refs'] = $refs;
		}
		$entry = array(
			'language'   => (string) $assoc_args['language'],
			'role'       => (string) $assoc_args['role'],
			'scope'      => $scope,
			'expires_at' => isset( $assoc_args['expires'] ) ? $this->end_of_day( (string) $assoc_args['expires'] ) : null,
			'note'       => isset( $assoc_args['note'] ) ? (string) $assoc_args['note'] : '',
		);
		$staff = Free_Library_Translation_Review_Provider::is_staff( $actor );
		if ( ! $staff && ! IARF_Translation_Review_V1::can_give( $actor, $entry, false ) ) {
			WP_CLI::error( 'This account may not give that role.' );
		}
		// A command line is an agent (review-v1.md section 3.6).
		$stored = IARF_Translation_Review_V1::add( (int) $user->ID, $entry, $actor, 'agent' );
		if ( is_wp_error( $stored ) ) {
			$data = (array) ( $stored->get_error_data() ?? array() );
			$fields = (array) ( $data['fields'] ?? array() );
			WP_CLI::error( $stored->get_error_code() . ( array() !== $fields ? ' (' . implode( ', ', array_map( 'strval', $fields ) ) . ')' : '' ) );
		}
		$this->print_json(
			array(
				'user'  => $this->person( $user ),
				'grant' => $stored,
			)
		);
	}

	/**
	 * Take a role away.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login or email.
	 *
	 * <grant-id>
	 * : The role's id, from the grants command.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 */
	public function withdraw( $args, $assoc_args ): void {
		unset( $assoc_args );
		$actor = $this->actor();
		$user = $this->user( (string) ( $args[0] ?? '' ) );
		$grant_id = (string) ( $args[1] ?? '' );
		$entry = null;
		foreach ( IARF_Translation_Review_V1::grants( (int) $user->ID ) as $candidate ) {
			if ( (string) ( $candidate['id'] ?? '' ) === $grant_id ) {
				$entry = $candidate;
				break;
			}
		}
		if ( null !== $entry && ! $this->entry_is_library( $entry ) ) {
			WP_CLI::error( 'That grant belongs to another review owner.' );
		}
		if ( ! Free_Library_Translation_Review_Provider::is_staff( $actor ) ) {
			if ( null === $entry || 'reviewer' !== (string) ( $entry['role'] ?? '' ) || ! IARF_Translation_Review_V1::can_give( $actor, $this->caller_entry( $entry ), false ) ) {
				WP_CLI::error( 'This account may not withdraw that role.' );
			}
		}
		$done = IARF_Translation_Review_V1::withdraw( (int) $user->ID, $grant_id );
		if ( is_wp_error( $done ) ) {
			WP_CLI::error( (string) $done->get_error_code() );
		}
		if ( true !== $done ) {
			WP_CLI::error( 'review_grant_not_found' );
		}
		$this->print_json(
			array(
				'user'      => $this->person( $user ),
				'withdrawn' => true,
			)
		);
	}

	/**
	 * List a person's valid roles.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login or email.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 */
	public function grants( $args, $assoc_args ): void {
		unset( $assoc_args );
		$actor = $this->actor();
		$user = $this->user( (string) ( $args[0] ?? '' ) );
		$grants = array();
		foreach ( IARF_Translation_Review_V1::grants( (int) $user->ID ) as $entry ) {
			if ( $this->entry_is_library( $entry ) ) {
				$grants[] = $entry;
			}
		}
		if ( ! Free_Library_Translation_Review_Provider::is_staff( $actor ) && $actor !== (int) $user->ID ) {
			$admitted = array();
			foreach ( $grants as $entry ) {
				if ( IARF_Translation_Review_V1::can_give( $actor, $this->caller_entry( $entry ), false ) ) {
					$admitted[] = $entry;
				}
			}
			if ( array() === $admitted ) {
				WP_CLI::error( 'This account may not list those roles.' );
			}
			$grants = $admitted;
		}
		$this->print_json(
			array(
				'user'   => $this->person( $user ),
				'grants' => $grants,
			)
		);
	}

	/**
	 * List who holds a role in a language.
	 *
	 * ## OPTIONS
	 *
	 * --language=<tag>
	 * : Language tag.
	 *
	 * [--role=<role>]
	 * : reviewer or editor.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Associative arguments.
	 */
	public function holders( $args, $assoc_args ): void {
		unset( $args );
		$actor = $this->actor();
		if ( empty( $assoc_args['language'] ) ) {
			WP_CLI::error( 'Pass --language.' );
		}
		$language = IARF_Translation_Review_V1::normalize_language( (string) $assoc_args['language'] );
		if ( null === $language ) {
			WP_CLI::error( 'review_language_unknown' );
		}
		$role = isset( $assoc_args['role'] ) ? (string) $assoc_args['role'] : null;
		if ( null !== $role ) {
			$roles = defined( 'IARF_Translation_Review_V1::ROLES' ) ? (array) IARF_Translation_Review_V1::ROLES : array( 'reviewer', 'editor' );
			if ( ! in_array( $role, $roles, true ) ) {
				WP_CLI::error( '--role must be one of: ' . implode( ', ', $roles ) . '.' );
			}
		}
		if ( ! Free_Library_Translation_Review_Provider::is_staff( $actor )
			&& 'editor' !== IARF_Translation_Review_V1::role( $actor, $language, 'library' )
		) {
			WP_CLI::error( 'This account may not list holders in that language.' );
		}
		$holders = array();
		foreach ( IARF_Translation_Review_V1::holders( $language, $role ) as $holder ) {
			$entries = array();
			foreach ( (array) $holder['entries'] as $entry ) {
				if ( $this->entry_is_library( $entry ) ) {
					$entries[] = $entry;
				}
			}
			if ( array() === $entries ) {
				continue;
			}
			$holder['entries'] = $entries;
			$holders[]         = $holder;
		}
		$ids = array();
		foreach ( $holders as $holder ) {
			$ids[] = (int) $holder['user_id'];
		}
		$names = Free_Library_Translation_Review_Provider::user_names( $ids );
		$out = array();
		foreach ( $holders as $holder ) {
			$out[] = array(
				'user'    => array(
					'id'   => (int) $holder['user_id'],
					'name' => (string) ( $names[ (int) $holder['user_id'] ] ?? '' ),
				),
				'entries' => $holder['entries'],
			);
		}
		$this->print_json( array( 'holders' => $out ) );
	}

	/**
	 * The acting account: the `--user` WP-CLI set, with the review layer ready.
	 *
	 * @return int
	 */
	private function actor(): int {
		$actor = (int) get_current_user_id();
		if ( $actor < 1 ) {
			WP_CLI::error( 'Pass --user naming the acting account.' );
		}
		if ( ! Free_Library_Translation_Review_Provider::ready() ) {
			WP_CLI::error( 'The review layer is not ready on this site.' );
		}
		return $actor;
	}

	/**
	 * A user from an ID, a login or an email, or an error.
	 *
	 * @param string $who Identifier.
	 * @return object
	 */
	private function user( string $who ) {
		$user = ctype_digit( $who ) ? get_user_by( 'id', (int) $who ) : ( str_contains( $who, '@' ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who ) );
		if ( ! $user ) {
			WP_CLI::error( 'There is no such user.' );
		}
		return $user;
	}

	/**
	 * Whether one stored grant belongs to this Library owner.
	 *
	 * The shared meta row may hold other owners' grants; a missing scope
	 * owner is this Library's, as the REST provider treats it.
	 *
	 * @param array<string,mixed> $entry Stored grant entry.
	 * @return bool Whether the entry is the Library's.
	 */
	private function entry_is_library( array $entry ): bool {
		$scope = is_array( $entry['scope'] ?? null ) ? $entry['scope'] : array();
		return 'library' === ( $scope['owner'] ?? 'library' );
	}

	/**
	 * Project one stored grant onto the fields can_give() admits.
	 *
	 * A stored entry also carries id, granted_by, granted_at and granted_via,
	 * which the contract's caller shape does not accept.
	 *
	 * @param array<string,mixed> $entry Stored grant entry.
	 * @return array<string,mixed> Caller-shaped entry.
	 */
	private function caller_entry( array $entry ): array {
		$projected = array();
		foreach ( array( 'language', 'role', 'scope', 'expires_at', 'assignment', 'note' ) as $field ) {
			if ( array_key_exists( $field, $entry ) ) {
				$projected[ $field ] = $entry[ $field ];
			}
		}
		return $projected;
	}

	/**
	 * @param object $user User.
	 * @return array{id:int,name:string}
	 */
	private function person( $user ): array {
		return array(
			'id'   => (int) $user->ID,
			'name' => (string) $user->display_name,
		);
	}

	/**
	 * The end of a day in the site's time zone, as the contract's UTC time.
	 *
	 * @param string $date YYYY-MM-DD.
	 */
	private function end_of_day( string $date ): string {
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $timezone );
		$errors = DateTimeImmutable::getLastErrors();
		if ( ! $parsed || ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ) {
			WP_CLI::error( '--expires must be a date, YYYY-MM-DD.' );
		}
		return $parsed->setTime( 23, 59, 59 )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
	}

	/** @param array<string,mixed> $value Value. */
	private function print_json( array $value ): void {
		WP_CLI::line( (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
}
